"""
Manual test script for BatchProcessor class
This can be run directly without pytest to verify functionality
"""

import os
import sys
import tempfile
import time
import shutil

# Add parent directory to path
sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

import pydicom
from pydicom.dataset import Dataset, FileDataset
import numpy as np

from src.database.batch_processor import BatchProcessor
from src.database.database_manager import DatabaseManager


def create_test_dicom(filepath: str, **kwargs) -> None:
    """Create a test DICOM file with specified metadata"""
    file_meta = Dataset()
    file_meta.MediaStorageSOPClassUID = '1.2.840.10008.5.1.4.1.1.2'
    file_meta.MediaStorageSOPInstanceUID = '1.2.3.4'
    file_meta.TransferSyntaxUID = '1.2.840.10008.1.2'
    
    ds = FileDataset(filepath, {}, file_meta=file_meta, preamble=b"\0" * 128)
    
    ds.PatientID = kwargs.get('PatientID', 'TEST123')
    ds.StudyDate = kwargs.get('StudyDate', '20240115')
    ds.Modality = kwargs.get('Modality', 'CT')
    ds.SeriesDescription = kwargs.get('SeriesDescription', 'Test Series')
    ds.SeriesNumber = kwargs.get('SeriesNumber', 1)
    
    ds.Rows = kwargs.get('Rows', 512)
    ds.Columns = kwargs.get('Columns', 512)
    ds.SamplesPerPixel = 1
    ds.PhotometricInterpretation = 'MONOCHROME2'
    ds.BitsAllocated = 16
    ds.BitsStored = 16
    ds.HighBit = 15
    ds.PixelRepresentation = 0
    
    pixel_array = np.zeros((ds.Rows, ds.Columns), dtype=np.uint16)
    ds.PixelData = pixel_array.tobytes()
    
    if 'SliceThickness' in kwargs:
        ds.SliceThickness = kwargs['SliceThickness']
    if 'PixelSpacing' in kwargs:
        ds.PixelSpacing = kwargs['PixelSpacing']
    if 'WindowCenter' in kwargs:
        ds.WindowCenter = kwargs['WindowCenter']
    if 'WindowWidth' in kwargs:
        ds.WindowWidth = kwargs['WindowWidth']
    
    ds.save_as(filepath, write_like_original=False)


def test_batch_import_all_valid_files():
    """Test batch import with all valid files"""
    print("Test 1: Batch import with all valid files...")
    
    # Create temporary database
    with tempfile.NamedTemporaryFile(suffix='.db', delete=False) as tmp_db:
        db_path = tmp_db.name
    
    # Create temporary directory
    temp_dir = tempfile.mkdtemp()
    
    try:
        # Setup database
        connection_string = f'sqlite:///{db_path}'
        db_manager = DatabaseManager(connection_st