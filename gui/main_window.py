"""
Interface Graphique Principale (PyQt5)
Application complète de traitement d'images médicales DICOM
"""

import sys
import numpy as np
from PyQt5.QtWidgets import (QApplication, QMainWindow, QWidget, QVBoxLayout, 
                             QHBoxLayout, QPushButton, QLabel, QFileDialog,
                             QSlider, QComboBox, QSpinBox, QTabWidget,
                             QTextEdit, QGroupBox, QGridLayout, QMessageBox)
from PyQt5.QtCore import Qt
from PyQt5.QtGui import QImage, QPixmap
import matplotlib
matplotlib.use('Qt5Agg')
from matplotlib.backends.backend_qt5agg import FigureCanvasQTAgg as FigureCanvas
from matplotlib.figure import Figure

# Import modules
import sys
import os
sys.path.insert(0, os.path.abspath(os.path.join(os.path.dirname(__file__), '..')))

from src.dicom_loader import DICOMLoader, DICOMDatabase
from src.histogram_ops import HistogramOperations
from src.spatial_filters import SpatialFilters
from src.edge_detection import EdgeDetection
from src.morphology import MorphologicalOperations
from src.segmentation import Segmentation
from src.reconstruction_3d import Reconstruction3D
from src.compression import ImageCompression


class MedicalImageApp(QMainWindow):
    """Application principale de traitement d'images médicales"""
    
    def __init__(self):
        super().__init__()
        self.current_image = None
        self.original_image = None
        self.volume = None
        self.current_slice = 0
        self.metadata = {}
        
        self.init_ui()
    
    def init_ui(self):
        """Initialise l'interface utilisateur"""
        self.setWindowTitle("Application de Traitement d'Images Médicales DICOM")
        self.setGeometry(100, 100, 1400, 900)
        
        # Widget central
        central_widget = QWidget()
        self.setCentralWidget(central_widget)
        
        # Layout principal
        main_layout = QHBoxLayout()
        central_widget.setLayout(main_layout)
        
        # Panneau gauche: Contrôles
        left_panel = self.create_control_panel()
        main_layout.addWidget(left_panel, 1)
        
        # Panneau central: Affichage image
        center_panel = self.create_display_panel()
        main_layout.addWidget(center_panel, 3)
        
        # Panneau droit: Métadonnées et histogramme
        right_panel = self.create_info_panel()
        main_layout.addWidget(right_panel, 1)
    
    def create_control_panel(self):
        """Crée le panneau de contrôles"""
        panel = QWidget()
        layout = QVBoxLayout()
        panel.setLayout(layout)
        
        # Bouton import DICOM
        btn_import = QPushButton("📁 Importer DICOM")
        btn_import.clicked.connect(self.import_dicom)
        layout.addWidget(btn_import)
        
        # Tabs pour différentes opérations
        tabs = QTabWidget()
        
        # Tab 1: Histogramme
        tab_hist = self.create_histogram_tab()
        tabs.addTab(tab_hist, "Histogramme")
        
        # Tab 2: Filtres
        tab_filters = self.create_filters_tab()
        tabs.addTab(tab_filters, "Filtres")
        
        # Tab 3: Contours
        tab_edges = self.create_edges_tab()
        tabs.addTab(tab_edges, "Contours")
        
        # Tab 4: Morphologie
        tab_morph = self.create_morphology_tab()
        tabs.addTab(tab_morph, "Morphologie")
        
        # Tab 5: Segmentation
        tab_seg = self.create_segmentation_tab()
        tabs.addTab(tab_seg, "Segmentation")
        
        # Tab 6: 3D
        tab_3d = self.create_3d_tab()
        tabs.addTab(tab_3d, "3D")
        
        # Tab 7: Compression
        tab_comp = self.create_compression_tab()
        tabs.addTab(tab_comp, "Compression")
        
        layout.addWidget(tabs)
        
        # Bouton reset
        btn_reset = QPushButton("🔄 Réinitialiser")
        btn_reset.clicked.connect(self.reset_image)
        layout.addWidget(btn_reset)
        
        layout.addStretch()
        
        return panel
    
    def create_display_panel(self):
        """Crée le panneau d'affichage"""
        panel = QWidget()
        layout = QVBoxLayout()
        panel.setLayout(layout)
        
        #