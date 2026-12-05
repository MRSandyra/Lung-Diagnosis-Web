# predict.py

from flask import Flask, request, jsonify
import tensorflow as tf
import numpy as np
from PIL import Image
import io
import os
import hmac
from pathlib import Path

app = Flask(__name__)
app.config['MAX_CONTENT_LENGTH'] = 6 * 1024 * 1024
MAX_IMAGE_BYTES = 5 * 1024 * 1024
Image.MAX_IMAGE_PIXELS = 25_000_000
API_TOKEN = os.environ.get('MODEL_API_TOKEN')
if not API_TOKEN:
    raise RuntimeError('MODEL_API_TOKEN wajib diatur sebelum layanan model dijalankan.')

# ========== CONFIGURATION ==========
MODEL_PATH = Path(__file__).resolve().parent / 'multimodal_medical_v3_auc0.7586_20250805_134028.h5'
LABELS = [
    "Cardiomegaly", "Infiltration", "Effusion", "Fibrosis", "Consolidation",
    "Emphysema", "Atelectasis", "Bronchitis", "Mass", "Pneumothorax", "Bronkiektasis"
]
SYMPTOM_KEYS = [
    "Batuk", "Sesak_napas", "Nyeri_dada", "Demam", "Wheezing", "Sianosis",
    "Penurunan_suara_napas", "Palpitasi", "Edema", "Kelelahan_penurunan_bb",
    "Batuk_darah", "Suara_usus_dada", "Kembung_perut"
]

# ========== LOAD MODEL ==========
model = tf.keras.models.load_model(str(MODEL_PATH), compile=False)

# ========== UTILITY FUNCTIONS ==========
def preprocess_image(image_bytes):
    with Image.open(io.BytesIO(image_bytes)) as source:
        source.verify()
    img = Image.open(io.BytesIO(image_bytes)).convert("RGB")
    img = img.resize((224, 224))
    img_array = np.array(img) / 255.0
    return np.expand_dims(img_array, axis=0)

def preprocess_symptoms(symptoms_list):
    symptoms_vector = [1.0 if key.lower() in [s.lower() for s in symptoms_list] else 0.0 for key in SYMPTOM_KEYS]
    return np.expand_dims(np.array(symptoms_vector, dtype=np.float32), axis=0)

# ========== ROUTES ==========
@app.route('/predict', methods=['POST'])
def predict():
    provided_token = request.headers.get('X-Model-Token', '')
    if not hmac.compare_digest(provided_token, API_TOKEN):
        return jsonify({'error': 'Unauthorized'}), 401

    if 'xray_image' not in request.files:
        return jsonify({'error': 'No image uploaded'}), 400

    image_file = request.files['xray_image']
    symptoms = request.form.getlist('symptoms[]') or []
    if len(symptoms) > len(SYMPTOM_KEYS) or any(symptom not in SYMPTOM_KEYS for symptom in symptoms):
        return jsonify({'error': 'Invalid symptom features'}), 400

    try:
        image_bytes = image_file.stream.read(MAX_IMAGE_BYTES + 1)
        if not image_bytes or len(image_bytes) > MAX_IMAGE_BYTES:
            return jsonify({'error': 'Image exceeds 5 MiB or is empty'}), 413
        img_tensor = preprocess_image(image_bytes)
        symptom_tensor = preprocess_symptoms(symptoms)
        preds = model.predict([img_tensor, symptom_tensor])[0]

        return jsonify({
            'scores': {LABELS[i]: float(preds[i]) for i in range(len(LABELS))}
        })

    except Exception:
        app.logger.exception('Model request failed')
        return jsonify({'error': 'Unable to process model request'}), 500

# ========== MAIN ==========
if __name__ == '__main__':
    app.run(host='127.0.0.1', port=5000, debug=False)
