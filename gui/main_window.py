"""
Fenêtre principale de l'application de traitement d'images médicales DICOM.

Panneau gauche : import et opérations (onglets)
Panneau central : affichage de l'image (et choix de la coupe pour un volume)
Panneau droit  : métadonnées DICOM et histogramme
"""
from __future__ import annotations

import glob
import os

import numpy as np
from matplotlib.backends.backend_qt5agg import FigureCanvasQTAgg as FigureCanvas
from matplotlib.figure import Figure
from PyQt5.QtCore import Qt
from PyQt5.QtWidgets import (QComboBox, QDoubleSpinBox, QFileDialog, QFormLayout,
                             QHBoxLayout, QLabel, QMainWindow, QMessageBox,
                             QPushButton, QSlider, QSpinBox, QTabWidget, QTextEdit,
                             QVBoxLayout, QWidget)

from src.compression import ImageCompression
from src.dicom_loader import DICOMLoader
from src.edge_detection import EdgeDetection
from src.histogram_ops import HistogramOperations
from src.morphology import MorphologicalOperations
from src.reconstruction_3d import Reconstruction3D
from src.segmentation import Segmentation
from src.spatial_filters import SpatialFilters


def to_uint8(image: np.ndarray) -> np.ndarray:
    """Ramène une image quelconque sur 0-255 (pour l'affichage et les opérations 8 bits)."""
    image = np.asarray(image, dtype=np.float64)
    lo, hi = float(image.min()), float(image.max())
    if hi <= lo:
        return np.zeros(image.shape, dtype=np.uint8)
    return ((image - lo) / (hi - lo) * 255).astype(np.uint8)


class MedicalImageApp(QMainWindow):
    """Application principale de traitement d'images médicales"""

    def __init__(self):
        super().__init__()
        self.original_image: np.ndarray | None = None   # coupe d'origine
        self.current_image: np.ndarray | None = None    # résultat affiché
        self.volume: np.ndarray | None = None           # série 3D (coupes, lignes, colonnes)
        self.current_slice = 0
        self.metadata: dict = {}
        self.init_ui()

    # ------------------------------------------------------------------ UI
    def init_ui(self):
        self.setWindowTitle("Application de Traitement d'Images Médicales DICOM")
        self.setGeometry(100, 100, 1400, 900)
        central = QWidget()
        self.setCentralWidget(central)
        layout = QHBoxLayout(central)
        layout.addWidget(self.create_control_panel(), 1)
        layout.addWidget(self.create_display_panel(), 3)
        layout.addWidget(self.create_info_panel(), 1)
        self.statusBar().showMessage("Importez un fichier DICOM ou un dossier de série")

    def create_control_panel(self):
        panel = QWidget()
        layout = QVBoxLayout(panel)

        btn_file = QPushButton("📁 Importer un fichier DICOM")
        btn_file.clicked.connect(self.import_dicom)
        layout.addWidget(btn_file)
        btn_dir = QPushButton("🗂️ Importer une série (dossier)")
        btn_dir.clicked.connect(self.import_series)
        layout.addWidget(btn_dir)

        tabs = QTabWidget()
        tabs.addTab(self.create_histogram_tab(), "Histogramme")
        tabs.addTab(self.create_filters_tab(), "Filtres")
        tabs.addTab(self.create_edges_tab(), "Contours")
        tabs.addTab(self.create_morphology_tab(), "Morphologie")
        tabs.addTab(self.create_segmentation_tab(), "Segmentation")
        tabs.addTab(self.create_3d_tab(), "3D")
        tabs.addTab(self.create_compression_tab(), "Compression")
        layout.addWidget(tabs)

        btn_reset = QPushButton("🔄 Réinitialiser")
        btn_reset.clicked.connect(self.reset_image)
        layout.addWidget(btn_reset)
        layout.addStretch()
        return panel

    def create_display_panel(self):
        panel = QWidget()
        layout = QVBoxLayout(panel)
        self.figure = Figure(figsize=(6, 6))
        self.canvas = FigureCanvas(self.figure)
        layout.addWidget(self.canvas)

        row = QHBoxLayout()
        self.slice_label = QLabel("Coupe : -")
        self.slice_slider = QSlider(Qt.Horizontal)
        self.slice_slider.setEnabled(False)
        self.slice_slider.valueChanged.connect(self.change_slice)
        row.addWidget(self.slice_label)
        row.addWidget(self.slice_slider)
        layout.addLayout(row)
        return panel

    def create_info_panel(self):
        panel = QWidget()
        layout = QVBoxLayout(panel)
        layout.addWidget(QLabel("<b>Métadonnées DICOM</b>"))
        self.metadata_text = QTextEdit()
        self.metadata_text.setReadOnly(True)
        layout.addWidget(self.metadata_text, 2)
        layout.addWidget(QLabel("<b>Histogramme</b>"))
        self.hist_figure = Figure(figsize=(3, 2.5))
        self.hist_canvas = FigureCanvas(self.hist_figure)
        layout.addWidget(self.hist_canvas, 1)
        return panel

    def _tab(self, buttons, form_rows=()):
        """Construit un onglet : champs de paramètres puis boutons d'action."""
        tab = QWidget()
        layout = QVBoxLayout(tab)
        if form_rows:
            form = QFormLayout()
            for label, widget in form_rows:
                form.addRow(label, widget)
            layout.addLayout(form)
        for text, slot in buttons:
            btn = QPushButton(text)
            btn.clicked.connect(slot)
            layout.addWidget(btn)
        layout.addStretch()
        return tab

    @staticmethod
    def _spin(lo, hi, value, step=1):
        box = QSpinBox()
        box.setRange(lo, hi)
        box.setSingleStep(step)
        box.setValue(value)
        return box

    @staticmethod
    def _dspin(lo, hi, value, step=0.05):
        box = QDoubleSpinBox()
        box.setRange(lo, hi)
        box.setSingleStep(step)
        box.setValue(value)
        return box

    def create_histogram_tab(self):
        return self._tab([
            ("Normalisation", lambda: self.apply(HistogramOperations.normalize_histogram)),
            ("Égalisation", lambda: self.apply(HistogramOperations.equalize_histogram)),
            ("Égalisation adaptative (CLAHE)",
             lambda: self.apply(HistogramOperations.adaptive_histogram_equalization)),
        ])

    def create_filters_tab(self):
        self.filter_size = self._spin(3, 15, 5, 2)
        self.filter_sigma = self._dspin(0.1, 10.0, 1.0, 0.1)
        return self._tab([
            ("Moyenneur", lambda: self.apply(
                lambda im: SpatialFilters.apply_filter(im, SpatialFilters.mean_filter(self.filter_size.value())))),
            ("Gaussien", lambda: self.apply(
                lambda im: SpatialFilters.apply_filter(
                    im, SpatialFilters.gaussian_filter(self.filter_size.value(), self.filter_sigma.value())))),
            ("Médian", lambda: self.apply(
                lambda im: SpatialFilters.median_filter(im, self.filter_size.value()))),
            ("Ajouter du bruit gaussien", lambda: self.apply(SpatialFilters.add_gaussian_noise, rescale=False)),
            ("Ajouter du bruit sel et poivre", lambda: self.apply(SpatialFilters.add_salt_pepper_noise, rescale=False)),
        ], [("Taille du noyau", self.filter_size), ("Sigma (gaussien)", self.filter_sigma)])

    def create_edges_tab(self):
        self.canny_low = self._dspin(0.01, 0.9, 0.05)
        self.canny_high = self._dspin(0.02, 1.0, 0.15)
        return self._tab([
            ("Canny", lambda: self.apply(lambda im: EdgeDetection.canny_edge_detection(
                im, self.canny_low.value(), self.canny_high.value()))),
            ("Laplacien (passages par zéro)", lambda: self.apply(EdgeDetection.laplacian_edge_detection)),
            ("Norme du gradient (Sobel)", lambda: self.apply(lambda im: EdgeDetection.compute_gradient(im)[0])),
        ], [("Seuil bas (Canny)", self.canny_low), ("Seuil haut (Canny)", self.canny_high)])

    def create_morphology_tab(self):
        self.morph_connectivity = QComboBox()
        self.morph_connectivity.addItems(["4", "8"])
        self.morph_size = self._spin(3, 15, 3, 2)

        def op(fn):
            def run(im):
                se = MorphologicalOperations.get_structuring_element(
                    int(self.morph_connectivity.currentText()), self.morph_size.value())
                return fn(im, se)
            return lambda: self.apply(run)

        return self._tab([
            ("Érosion", op(MorphologicalOperations.erosion)),
            ("Dilatation", op(MorphologicalOperations.dilation)),
            ("Ouverture", op(MorphologicalOperations.opening)),
            ("Fermeture", op(MorphologicalOperations.closing)),
            ("Gradient morphologique", op(MorphologicalOperations.morphological_gradient)),
            ("Top-hat", op(MorphologicalOperations.top_hat)),
        ], [("Connexité", self.morph_connectivity), ("Taille", self.morph_size)])

    def create_segmentation_tab(self):
        self.seg_threshold = self._spin(0, 255, 128)
        self.seg_classes = self._spin(2, 8, 3)
        return self._tab([
            ("Otsu", lambda: self.apply(lambda im: Segmentation.otsu_threshold(im)[1], report=lambda im: (
                f"Seuil d'Otsu : {Segmentation.otsu_threshold(im)[0]}"))),
            ("Seuil global", lambda: self.apply(
                lambda im: Segmentation.global_threshold(im, self.seg_threshold.value()))),
            ("Seuil adaptatif", lambda: self.apply(Segmentation.adaptive_threshold)),
            ("K-means", lambda: self.apply(
                lambda im: Segmentation.kmeans_segmentation(im, self.seg_classes.value())[0])),
            ("Multi-seuils", lambda: self.apply(
                lambda im: Segmentation.multi_threshold(im, self.seg_classes.value())[1])),
        ], [("Seuil global", self.seg_threshold), ("Nombre de classes", self.seg_classes)])

    def create_3d_tab(self):
        self.proj_axis = QComboBox()
        self.proj_axis.addItems(["Axiale (0)", "Coronale (1)", "Sagittale (2)"])
        return self._tab([
            ("Projection d'intensité maximale (MIP)",
             lambda: self.project(Reconstruction3D.maximum_intensity_projection)),
            ("Projection d'intensité minimale (MinIP)",
             lambda: self.project(Reconstruction3D.minimum_intensity_projection)),
            ("Projection d'intensité moyenne",
             lambda: self.project(Reconstruction3D.average_intensity_projection)),
        ], [("Axe", self.proj_axis)])

    def create_compression_tab(self):
        self.jpeg_quality = self._spin(1, 100, 50)
        return self._tab([("Compresser (DCT 8x8)", self.compress)],
                         [("Qualité", self.jpeg_quality)])

    # ------------------------------------------------------------- Import
    def import_dicom(self):
        path, _ = QFileDialog.getOpenFileName(
            self, "Ouvrir un fichier DICOM", "", "DICOM (*.dcm *.DCM);;Tous les fichiers (*)")
        if path:
            self.load_file(path)

    def import_series(self):
        folder = QFileDialog.getExistingDirectory(self, "Choisir le dossier de la série")
        if folder:
            self.load_folder(folder)

    def load_file(self, path: str):
        try:
            image, metadata = DICOMLoader.load_dicom(path)
        except Exception as exc:  # fichier illisible ou non DICOM
            self.error(f"Impossible de lire ce fichier DICOM :\n{exc}")
            return
        self.volume = None
        self.slice_slider.setEnabled(False)
        self.slice_label.setText("Coupe : 1/1")
        self.set_image(image, metadata, os.path.basename(path))

    def load_folder(self, folder: str):
        files = sorted(glob.glob(os.path.join(folder, "*.dcm")) + glob.glob(os.path.join(folder, "*.DCM")))
        if not files:
            self.error("Aucun fichier .dcm dans ce dossier.")
            return
        try:
            volume, metadata = DICOMLoader.load_series(files)
        except Exception as exc:
            self.error(f"Impossible de charger la série (coupes de tailles différentes ?) :\n{exc}")
            return
        self.volume = volume
        self.slice_slider.blockSignals(True)
        self.slice_slider.setRange(0, volume.shape[0] - 1)
        self.slice_slider.setValue(volume.shape[0] // 2)
        self.slice_slider.blockSignals(False)
        self.slice_slider.setEnabled(volume.shape[0] > 1)
        self.current_slice = volume.shape[0] // 2
        self.slice_label.setText(f"Coupe : {self.current_slice + 1}/{volume.shape[0]}")
        self.set_image(volume[self.current_slice], metadata, f"{len(files)} coupes")

    def set_image(self, image, metadata, source):
        self.original_image = image
        self.current_image = image
        self.metadata = metadata
        self.metadata_text.setPlainText("\n".join(f"{k} : {v}" for k, v in metadata.items()))
        self.display(f"Original ({source})")

    def change_slice(self, index: int):
        if self.volume is None:
            return
        self.current_slice = index
        self.slice_label.setText(f"Coupe : {index + 1}/{self.volume.shape[0]}")
        self.original_image = self.volume[index]
        self.current_image = self.original_image
        self.display("Original")

    # --------------------------------------------------------- Traitements
    def require_image(self) -> bool:
        if self.current_image is None:
            self.error("Importez d'abord une image DICOM.")
            return False
        return True

    def apply(self, operation, rescale=True, report=None):
        """Applique une opération à l'image affichée (convertie en 0-255 si besoin)."""
        if not self.require_image():
            return
        source = to_uint8(self.current_image) if rescale else self.current_image
        try:
            result = operation(source)
        except Exception as exc:
            self.error(f"L'opération a échoué :\n{exc}")
            return
        self.current_image = np.asarray(result)
        name = getattr(operation, "__name__", "traitement")
        self.display("Résultat" if name == "<lambda>" else name)
        if report:
            self.statusBar().showMessage(report(source))

    def project(self, projection):
        if self.volume is None or self.volume.shape[0] < 2:
            self.error("Les projections demandent une série : importez un dossier contenant plusieurs coupes.")
            return
        axis = self.proj_axis.currentIndex()
        self.current_image = projection(self.volume, axis=axis)
        self.display(f"Projection ({self.proj_axis.currentText()})")

    def compress(self):
        if not self.require_image():
            return
        original = to_uint8(self.current_image)
        quality = self.jpeg_quality.value()
        blocks, shape = ImageCompression.compress_image(original, quality)
        restored = ImageCompression.decompress_image(blocks, shape, quality)
        psnr = ImageCompression.calculate_psnr(original, restored)
        ratio = ImageCompression.calculate_compression_ratio(original, blocks)
        self.current_image = restored
        self.display(f"Compression qualité {quality}")
        self.statusBar().showMessage(f"PSNR : {psnr:.2f} dB  |  taux de compression : {ratio:.2f}")

    def reset_image(self):
        if self.original_image is not None:
            self.current_image = self.original_image
            self.display("Original")

    # ----------------------------------------------------------- Affichage
    def display(self, title: str):
        self.figure.clear()
        ax = self.figure.add_subplot(111)
        ax.imshow(self.current_image, cmap="gray")
        ax.set_title(title)
        ax.axis("off")
        self.canvas.draw_idle()
        self.update_histogram()

    def update_histogram(self):
        self.hist_figure.clear()
        ax = self.hist_figure.add_subplot(111)
        hist, bins = HistogramOperations.compute_histogram(to_uint8(self.current_image))
        ax.bar(bins[:-1], hist, width=1.0, color="steelblue")
        ax.set_xlim(0, 255)
        ax.tick_params(labelsize=7)
        self.hist_figure.tight_layout()
        self.hist_canvas.draw_idle()

    def error(self, message: str):
        QMessageBox.warning(self, "Erreur", message)
