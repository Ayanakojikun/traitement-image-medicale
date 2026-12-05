# Traitement d'images médicales DICOM

Projet de traitement d'images médicales en deux parties :

1. **Application de bureau (Python / PyQt5)** : import de fichiers ou de séries DICOM, opérations classiques de traitement d'image implémentées dans `src/`, affichage des métadonnées et de l'histogramme.
2. **Application web (PHP / MySQL / Three.js)** : envoi d'images, visionneuse, reconstruction 3D et synchronisation avec un serveur DICOM **Orthanc**.

Projet académique — Génie biomédical, UM6SS (Rabat).

## Application de bureau

```bash
pip install -r requirements.txt
python main.py
```

Une coupe CT anonymisée est fournie pour essayer : `samples/ct_anonymise.dcm`.

| Onglet | Opérations |
|---|---|
| Histogramme | normalisation, égalisation, égalisation adaptative (CLAHE) |
| Filtres | moyenneur, gaussien, médian, ajout de bruit gaussien / sel et poivre |
| Contours | Canny (gradient, suppression des non-maxima, double seuil, hystérésis), Laplacien, norme du gradient |
| Morphologie | érosion, dilatation, ouverture, fermeture, gradient, top-hat (connexité 4 ou 8) |
| Segmentation | Otsu, seuil global, seuil adaptatif, k-means, multi-seuils |
| 3D (série) | projections d'intensité maximale, minimale et moyenne sur les 3 axes |
| Compression | DCT par blocs 8×8 avec quantification (type JPEG), PSNR et taux de compression |

Les algorithmes (convolution, Canny, morphologie, Otsu, DCT…) sont implémentés à la main dans `src/`, à des fins pédagogiques.

## Application web

Dossier `web/` (XAMPP, PHP 8, MySQL, Orthanc sur le port 8042).

1. Copier le projet dans `htdocs/` et créer la base avec `web/seed_data.sql`.
2. Régler `web/config.php`, ou définir les variables d'environnement : `DICOM_PYTHON`, `DICOM_PYTHON_SITE_PACKAGES`, `ORTHANC_URL`, `ORTHANC_USER`, `ORTHANC_PASS`, `DICOM_DB_HOST`, `DICOM_DB_USER`, `DICOM_DB_PASS`, `DICOM_DB_NAME`.
3. Ouvrir `http://localhost/<dossier>/web/`.

Pages principales : `upload.php` (envoi), `viewer.php` (visionneuse), `viewer_3d.php` et `analysis_3d.php` (reconstruction 3D via `reconstruct_3d.py`), `orthanc.php` / `orthanc_viewer.php` / `orthanc_sync.php` (échange avec Orthanc). Le module `src/database/` importe les métadonnées DICOM dans une base SQL (SQLite, MySQL ou PostgreSQL via SQLAlchemy).

## Structure

```
main.py            lance l'application de bureau
gui/               fenêtre PyQt5
src/               algorithmes de traitement d'image
src/database/      extraction des métadonnées et import en base
web/               application web PHP + Orthanc + Three.js
samples/           coupe CT anonymisée de démonstration
tests/             tests automatiques (pytest)
```

## Tests

```bash
pip install pytest hypothesis
python -m pytest -q tests
```

50 tests : import en base, extraction des métadonnées, chaque famille d'algorithmes sur la coupe d'exemple, et ouverture de l'interface. Ils tournent sur GitHub Actions à chaque push.

## Données

Aucune donnée patient n'est versionnée : le dossier `uploads/` est ignoré par Git, et l'image d'exemple est anonymisée (nom du patient « Anonymized »).
