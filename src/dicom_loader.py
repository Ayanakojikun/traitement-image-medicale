"""
Module 1: Chargement et Base de Données DICOM
Objectifs:
- Importer fichiers DICOM (IRM, Scanner, Radiographie)
- Extraire métadonnées (équivalent dicominfo)
- Lire matrices d'intensité (équivalent dicomread)
- Construire base organisée
"""

import pydicom
import numpy as np
import os
from pathlib import Path
from typing import Dict, List, Tuple
import SimpleITK as sitk


class DICOMDatabase:
    """Base de données organisée pour fichiers DICOM"""
    
    def __init__(self):
        self.database = {}
        
    def add_dicom(self, filepath: str):
        """Ajoute un fichier DICOM à la base"""
        try:
            ds = pydicom.dcmread(filepath)
            
            # Extraction métadonnées
            patient_id = getattr(ds, 'PatientID', 'Unknown')
            modality = getattr(ds, 'Modality', 'Unknown')
            study_date = getattr(ds, 'StudyDate', 'Unknown')
            series_uid = getattr(ds, 'SeriesInstanceUID', 'Unknown')
            
            # Organisation hiérarchique
            if patient_id not in self.database:
                self.database[patient_id] = {}
            if modality not in self.database[patient_id]:
                self.database[patient_id][modality] = {}
            if study_date not in self.database[patient_id][modality]:
                self.database[patient_id][modality][study_date] = {}
            if series_uid not in self.database[patient_id][modality][study_date]:
                self.database[patient_id][modality][study_date][series_uid] = []
                
            self.database[patient_id][modality][study_date][series_uid].append(filepath)
            
            return True
        except Exception as e:
            print(f"Erreur chargement {filepath}: {e}")
            return False
    
    def load_directory(self, directory: str):
        """Charge tous les fichiers DICOM d'un répertoire"""
        count = 0
        for root, dirs, files in os.walk(directory):
            for file in files:
                if file.endswith('.dcm') or file.endswith('.DCM'):
                    filepath = os.path.join(root, file)
                    if self.add_dicom(filepath):
                        count += 1
        return count
    
    def get_summary(self) -> str:
        """Retourne un résumé de la base"""
        summary = "=== Base de Données DICOM ===\n"
        for patient_id, modalities in self.database.items():
            summary += f"\nPatient: {patient_id}\n"
            for modality, dates in modalities.items():
                summary += f"  Modalité: {modality}\n"
                for date, series in dates.items():
                    summary += f"    Date: {date}\n"
                    for series_uid, files in series.items():
                        summary += f"      Série: {series_uid[:20]}... ({len(files)} fichiers)\n"
        return summary


class DICOMLoader:
    """Chargeur de fichiers DICOM avec extraction métadonnées"""
    
    @staticmethod
    def load_dicom(filepath: str) -> Tuple[np.ndarray, Dict]:
        """
        Charge un fichier DICOM et extrait métadonnées
        
        Returns:
            image: Matrice d'intensité (numpy array)
            metadata: Dictionnaire de métadonnées
        """
        ds = pydicom.dcmread(filepath)
        
        # Extraction matrice d'intensité
        image = ds.pixel_array.astype(np.float32)
        
        # Extraction métadonnées complètes
        metadata = {
            'PatientID': getattr(ds, 'PatientID', 'N/A'),
            'PatientName': str(getattr(ds, 'PatientName', 'N/A')),
            'Modality': getattr(ds, 'Modality', 'N/A'),
            'StudyDate': getattr(ds, 'StudyDate', 'N/A'),
            'SeriesDescription': getattr(ds, 'SeriesDescription', 'N/A'),
            'SeriesInstanceUID': getattr(ds, 'SeriesInstanceUID', 'N/A'),
            'Dimensions': image.shape,
            'PixelSpacing': getattr(ds, 'PixelSpacing', [1.0, 1.0]),
            'SliceThickness': getattr(ds, 'SliceThickness', 'N/A'),
            'Rows': getattr(ds, 'Rows', image.shape[0]),
            'Columns': getattr(ds, 'Columns', image.shape[1]),
            'BitsAllocated': getattr(ds, 'BitsAllocated', 'N/A'),
            'BitsStored': getattr(ds, 'BitsStored', 'N/A'),
            'WindowCenter': getattr(ds, 'WindowCenter', 'N/A'),
            'WindowWidth': getattr(ds, 'WindowWidth', 'N/A'),
        }
        
        return image, metadata
    
    @staticmethod
    def load_series(filepaths: List[str]) -> Tuple[np.ndarray, Dict]:
        """
        Charge une série DICOM complète (multiple slices)
        
        Returns:
            volume: Volume 3D (numpy array)
            metadata: Métadonnées de la série
        """
        slices = []
        metadata_list = []
        
        for filepath in sorted(filepaths):
            image, metadata = DICOMLoader.load_dicom(filepath)
            slices.append(image)
            metadata_list.append(metadata)
        
        # Empilement des slices
        volume = np.stack(slices, axis=0)
        
        # Métadonnées globales
        series_metadata = metadata_list[0].copy()
        series_metadata['Dimensions'] = volume.shape
        series_metadata['NumberOfSlices'] = len(slices)
        
        return volume, series_metadata
    
    @staticmethod
    def print_metadata(metadata: Dict):
        """Affiche les métadonnées de manière formatée"""
        print("\n=== Métadonnées DICOM ===")
        for key, value in metadata.items():
            print(f"{key:25s}: {value}")
        print("=" * 50)


# Exemple d'utilisation
if __name__ == "__main__":
    # Test chargement fichier unique
    # image, metadata = DICOMLoader.load_dicom("path/to/dicom.dcm")
    # DICOMLoader.print_metadata(metadata)
    
    # Test base de données
    db = DICOMDatabase()
    # db.load_directory("data/")
    # print(db.get_summary())
    pass
