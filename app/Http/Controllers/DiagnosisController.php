<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use App\Models\Diagnosis;
use App\Models\DiagnosisLabel;
use App\Models\DiagnosisSymptom;


class DiagnosisController extends Controller
{
    private function xrayExpired($uploadedAt)
    {
        return !$uploadedAt || now()->diffInHours($uploadedAt) >= (int) config('app.xray_retention_hours', 24);
    }

    // Mapping gejala dari form ke format yang dikenali Flask
    private $modelSymptoms = [
        'Batuk', 'Sesak_napas', 'Nyeri_dada', 'Demam', 'Wheezing', 'Sianosis',
        'Penurunan_suara_napas', 'Palpitasi', 'Edema', 'Kelelahan_penurunan_bb',
        'Batuk_darah', 'Suara_usus_dada', 'Kembung_perut'
    ];

    public function showSymptomForm(Request $request)
    {
        $xrayPath = $request->session()->get('xray_image_path');
        $uploadedAt = $request->session()->get('xray_uploaded_at');
        $xrayOriginalName = $request->session()->get('xray_original_name');

        if (!$xrayPath || $this->xrayExpired($uploadedAt) || !Storage::disk('private')->exists($xrayPath)) {
            if ($xrayPath) Storage::disk('private')->delete($xrayPath);
            $request->session()->forget(['xray_image_path', 'xray_uploaded_at', 'xray_original_name']);
            return redirect('/')->withErrors(['xray_image' => 'Silakan unggah X-ray terlebih dahulu.']);
        }

        return view('symptom', [
            'xrayUrl' => route('xray.view', ['filename' => basename($xrayPath)]),
            'xrayOriginalName' => $xrayOriginalName
        ]);
    }

    public function uploadXray(Request $request)
    {
        $request->validate([
            'xray_image' => 'required|image|mimes:jpg,jpeg,png|max:5120'
        ]);

        $image = $request->file('xray_image');
        $previousPath = $request->session()->get('xray_image_path');
        if ($previousPath) Storage::disk('private')->delete($previousPath);
        $originalName = $image->getClientOriginalName();
        $path = $image->storeAs('xray-uploads', Str::uuid().'.'.$image->extension(), 'private');

        // Simpan path gambar dan nama asli di session
        $request->session()->put('xray_image_path', $path);
        $request->session()->put('xray_uploaded_at', now()->toIso8601String());
        $request->session()->put('xray_original_name', $originalName);

        // Arahkan ke form input gejala dengan pesan sukses
        return redirect('/symptom')->with('success', 'File X-ray berhasil diunggah: ' . $originalName);
    }

    public function processDiagnosis(Request $request)
    {
        Log::info('=== Starting Diagnosis Process ===');
        
        // Validasi input
        $request->validate([
            'symptoms' => 'nullable|array|max:13',
            'symptoms.*' => ['string', 'distinct', function ($attribute, $value, $fail) {
                if (!in_array($value, $this->modelSymptoms, true)) {
                    $fail('Fitur gejala tidak valid.');
                }
            }]
        ]);

        // Ambil path gambar X-ray dan nama asli dari session
        $path = $request->session()->get('xray_image_path');
        $uploadedAt = $request->session()->get('xray_uploaded_at');
        $originalName = $request->session()->get('xray_original_name');
        
        if (!$path || $this->xrayExpired($uploadedAt) || !Storage::disk('private')->exists($path)) {
            if ($path) Storage::disk('private')->delete($path);
            $request->session()->forget(['xray_image_path', 'xray_uploaded_at', 'xray_original_name']);
            Log::warning('X-ray missing or expired before inference');
            return redirect('/')->withErrors(['xray_image' => 'File X-ray tidak ditemukan.']);
        }

        // Ambil file path dan nama file
        $fullPath = Storage::disk('private')->path($path);
        $filename = basename($path);
        $originalSymptoms = $request->input('symptoms', []) ?? [];
        $modelSymptoms = $originalSymptoms;

        try {
            if (!config('services.model.token')) {
                throw new \RuntimeException('MODEL_API_TOKEN belum dikonfigurasi.');
            }

            // Siapkan multipart data dengan format yang benar
            $multipartData = [
                [
                    'name' => 'xray_image',
                    'contents' => file_get_contents($fullPath),
                    'filename' => $filename
                ]
            ];

            // Tambahkan setiap symptom sebagai field terpisah
            foreach ($modelSymptoms as $symptom) {
                $multipartData[] = [
                    'name' => 'symptoms[]',
                    'contents' => $symptom
                ];
            }

            Log::info('Sending request to Flask API...');

            // Kirim ke Flask API dengan timeout yang cukup
            $response = Http::timeout(60)
                ->withHeader('X-Model-Token', config('services.model.token'))
                ->asMultipart()
                ->post(rtrim(config('services.model.url'), '/').'/predict', $multipartData);

            Log::info('Flask API Response', [
                'status' => $response->status(),
                'successful' => $response->successful()
            ]);

            if (!$response->successful()) {
                Log::error('Flask API Error', [
                    'status' => $response->status()
                ]);
                throw new \Exception("Gagal menerima respon dari model Python. Status: " . $response->status());
            }

            $result = $response->json();
            
            // Validasi struktur response
            if (!isset($result['scores']) || !is_array($result['scores'])) {
                throw new \Exception("Format response dari Flask API tidak sesuai");
            }

            $scores = $result['scores'];
            foreach ($scores as $score) {
                if (!is_numeric($score) || $score < 0 || $score > 1) {
                    throw new \Exception("Skor keluaran model tidak valid");
                }
            }

        } catch (\Exception $e) {
            Log::error('Diagnosis Processing Error', [
                'exception' => get_class($e)
            ]);
            
            return back()->withErrors(['model' => 'Layanan model gagal memproses permintaan. Periksa konfigurasi atau coba lagi nanti.']);
        }

        // Simpan secara atomik: jangan tampilkan alur tersimpan jika persistensi gagal.
        if (Auth::check()) {
            try {
                DB::transaction(function () use ($result, $originalSymptoms) {
                    $record = Diagnosis::create([
                        'user_id' => Auth::user()->user_id,
                        'diagnosis_date' => now()->toDateString()
                    ]);

                    foreach ($result['scores'] as $label => $score) {
                        DiagnosisLabel::create([
                            'diagnosis_id' => $record->diagnosis_id,
                            'label_name' => $label,
                            'label_cscore' => $score
                        ]);
                    }

                    foreach ($originalSymptoms as $symptom) {
                        DiagnosisSymptom::create([
                            'diagnosis_id' => $record->diagnosis_id,
                            'symptom_name' => $symptom
                        ]);
                    }
                });
            } catch (\Exception $e) {
                Log::error('Model scores could not be saved', ['exception' => get_class($e)]);
                return back()->withErrors(['model' => 'Skor model tidak dapat disimpan. Silakan coba lagi.']);
            }
        }

        $labelsAtThreshold = array_keys(array_filter($scores, function ($score) {
            return $score >= 0.5;
        }));

        return view('result', [
            'xrayUrl' => route('xray.view', ['filename' => basename($path)]),
            'scores' => $scores,
            'labelsAtThreshold' => $labelsAtThreshold,
            'selectedSymptoms' => $originalSymptoms
        ]);
    }

    public function viewXray(Request $request, string $filename)
    {
        $path = $request->session()->get('xray_image_path');
        $uploadedAt = $request->session()->get('xray_uploaded_at');

        abort_unless(
            $path && !$this->xrayExpired($uploadedAt)
                && basename($path) === $filename && Storage::disk('private')->exists($path),
            404
        );

        $mime = Storage::disk('private')->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png'], true), 404);

        return response()->file(Storage::disk('private')->path($path), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function userHistory()
    {
        $user = Auth::user();
        $diagnoses = $user->diagnoses()->with(['labels', 'symptoms'])->latest()->get();
    
        return view('user', [
            'diagnoses' => $diagnoses
        ]);
    }
    

    public function showUserDashboard(Request $request)
    {
        $user = Auth::user();
        $view = $request->query('view', 'history'); // default: riwayat

        $diagnoses = [];
        if ($view === 'history') {
            $diagnoses = Diagnosis::with(['labels', 'symptoms'])
                ->where('user_id', $user->user_id) // Gunakan primary key yang benar
                ->latest('diagnosis_date')
                ->get();
        }

        return view('user', [
            'view' => $view,
            'user' => $user,
            'diagnoses' => $diagnoses
        ]);
    }

}
