"""
Unit tests for DICOMImporter class
"""

import os
import tempfile
import time

import pytest
import numpy as np
from pydicom.dataset import Dataset, FileDataset

from src.database.dicom_importer import DICOMImporter
from src.database.database_manager import DatabaseManager


def create_test_dicom(filepath: str, **kwargs) -> None:
    """
    Create a test DICOM file with specified metadata
    
    Args:
        filepath: Path where to save the DICOM file
        **kwargs: DICOM tags to set (PatientID, StudyDate, Modality, etc.)
    """
    # Create a minimal DICOM dataset
    file_meta = Dataset()
    file_meta.MediaStorageSOPClassUID = '1.2.840.10008.5.1.4.1.1.2'
    file_meta.MediaStorageSOPInstanceUID = '1.2.3.4'
    file_meta.TransferSyntaxUID = '1.2.840.10008.1.2'
    
    ds = FileDataset(filepath, {}, file_meta=file_meta, preamble=b"\0" * 128)
    
    # Set default values
    ds.PatientID = kwargs.get('PatientID', 'TEST123')
    ds.StudyDate = kwargs.get('StudyDate', '20240115')
    ds.Modality = kwargs.get('Modality', 'CT')
    ds.SeriesDescription = kwargs.get('SeriesDescription', 'Test Series')
    ds.SeriesNumber = kwargs.get('SeriesNumber', 1)
    
    # Set image dimensions
    ds.Rows = kwargs.get('Rows', 512)
    ds.Columns = kwargs.get('Columns', 512)
    ds.SamplesPerPixel = 1
    ds.PhotometricInterpretation = 'MONOCHROME2'
    ds.BitsAllocated = 16
    ds.BitsStored = 16
    ds.HighBit = 15
    ds.PixelRepresentation = 0
    
    # Create pixel data
    pixel_array = np.zeros((ds.Rows, ds.Columns), dtype=np.uint16)
    ds.PixelData = pixel_array.tobytes()
    
    # Set optional fields if provided
    if 'SliceThickness' in kwargs:
        ds.SliceThickness = kwargs['SliceThickness']
    if 'PixelSpacing' in kwargs:
        ds.PixelSpacing = kwargs['PixelSpacing']
    if 'WindowCenter' in kwargs:
        ds.WindowCenter = kwargs['WindowCenter']
    if 'WindowWidth' in kwargs:
        ds.WindowWidth = kwargs['WindowWidth']
    
    # Save the DICOM file
    ds.save_as(filepath, write_like_original=False)


@pytest.fixture
def temp_database():
    """Create a temporary SQLite database for testing"""
    with tempfile.NamedTemporaryFile(suffix='.db', delete=False) as tmp:
        db_path = tmp.name
    
    connection_string = f'sqlite:///{db_path}'
    db_manager = DatabaseManager(connection_string, backend='sqlite')
    db_manager.create_schema()
    
    yield db_manager
    
    # Cleanup
    db_manager.close()
    if os.path.exists(db_path):
        os.unlink(db_path)


@pytest.fixture
def importer(temp_database):
    """Create a DICOMImporter instance with temporary database"""
    return DICOMImporter(temp_database)


class TestDICOMImporter:
    """Test suite for DICOMImporter class"""
    
    def test_init(self, temp_database):
        """Test DICOMImporter initialization"""
        importer = DICOMImporter(temp_database)
        assert importer.db_manager is temp_database
        assert importer.extractor is not None
    
    def test_import_file_success(self, importer):
        """Test successful import with valid DICOM file"""
        with tempfile.NamedTemporaryFile(suffix='.dcm', delete=False) as tmp:
            tmp_path = tmp.name
        
        try:
            # Create test DICOM file
            create_test_dicom(
                tmp_path,
                PatientID='PATIENT001',
                StudyDate='20240115',
                Modality='CT',
                SeriesDescription='Chest CT',
                SeriesNumber=1,
                Rows=512,
                Columns=512,
                SliceThickness=5.0,
                PixelSpacing=[0.5, 0.5],
                WindowCenter=40,
                WindowWidth=400
            )
            
            # Import file
            success, message = importer.import_file(tmp_path)
            
            # Verify success
            assert success is True
            assert 'Successfully imported' in message
            assert 'record_id=' in message
            
            # Verify record was inserted in database
            records = importer.db_manager.query_images()
            assert len(records) == 1
            assert records[0]['modality'] == 'CT'
            assert records[0]['study_date'] == '20240115'
            
        finally:
            if os.path.exists(tmp_path):
                os.unlink(tmp_path)
    
    def test_import_file_not_found(self, importer):
        """Test error handling for non-existent file path"""
        success, message = importer.import_file('/nonexistent/file.dcm')
        
        assert success is False
        assert 'File not found' in message
    
    def test_import_file_invalid_dicom(self, importer):
        """Test error handling for non-DICOM file"""
        with tempfile.NamedTemporaryFile(suffix='.txt', delete=False) as tmp:
            tmp.write(b'This is not a DICOM file')
            tmp_path = tmp.name
        
        try:
            success, message = importer.import_file(tmp_path)
            
            assert success is False
            assert 'Invalid DICOM file' in message
            
        finally:
            if os.path.exists(tmp_path):
                os.unlink(tmp_path)
    
    def test_import_file_duplicate_update(self, importer):
        """Test duplicate file update behavior"""
        with tempfile.NamedTemporaryFile(suffix='.dcm', delete=False) as tmp:
            tmp_path = tmp.name
        
        try:
            # Create test DICOM file
            create_test_dicom(
                tmp_path,
                PatientID='PATIENT002',
                StudyDate='20240116',
                Modality='MR',
                SeriesDescription='Brain MRI',
                SeriesNumber=1,
                Rows=256,
                Columns=256
            )
            
            # Import file first time
            success1, message1 = importer.import_file(tmp_path)
            assert success1 is True
            
            # Verify one record exists
            records = importer.db_manager.query_images()
            assert len(records) == 1
            first_timestamp = records[0]['import_timestamp']
            
            # Wait a bit to ensure timestamp difference
            time.sleep(0.1)
            
            # Import same file again
            success2, message2 = importer.import_file(tmp_path)
            assert success2 is True
            
            # Verify still only one record exists (updated, not duplicated)
            records = importer.db_manager.query_images()
            assert len(records) == 1
            second_timestamp = records[0]['import_timestamp']
            
            # Verify timestamp was updated
            assert second_timestamp > first_timestamp
            
        finally:
            if os.path.exists(tmp_path):
                os.unlink(tmp_path)
    
    def test_import_file_performance(self, importer):
        """Test performance requirement (<500ms for <100MB files)"""
        with tempfile.NamedTemporaryFile(suffix='.dcm', delete=False) as tmp:
            tmp_path = tmp.name
        
        try:
            # Create test DICOM file (small file, well under 100MB)
            create_test_dicom(
                tmp_path,
                PatientID='PATIENT003',
                StudyDate='20240117',
                Modality='CT',
                SeriesDescription='Performance Test',
                SeriesNumber=1,
                Rows=512,
                Columns=512
            )
            
            # Verify file size is under 100MB
            file_size = os.path.getsize(tmp_path)
            assert file_size < 100 * 1024 * 1024
            
            # Measure import time
            start_time = time.time()
            success, message = importer.import_file(tmp_path)
            elapsed_time = time.time() - start_time
            
            # Verify success
            assert success is True
            
            # Verify performance requirement
            assert elapsed_time < 0.5, f"Import took {elapsed_time:.3f}s, exceeds 500ms requirement"
            
        finally:
            if os.path.exists(tmp_path):
                os.unlink(tmp_path)
    
    def test_import_file_invalid_metadata(self, importer):
        """Test error handling for DICOM file with invalid metadata"""
        with tempfile.NamedTemporaryFile(suffix='.dcm', delete=False) as tmp:
            tmp_path = tmp.name
        
        try:
            # Create test DICOM file with invalid modality
            create_test_dicom(
                tmp_path,
                PatientID='PATIENT004',
                StudyDate='20240118',
                Modality='INVALID',  # Invalid modality code
                SeriesDescription='Invalid Test',
                SeriesNumber=1,
                Rows=512,
                Columns=512
            )
            
            # Import file
            success, message = importer.import_file(tmp_path)
            
            # Verify failure due to invalid metadata
            assert success is False
            assert 'Invalid metadata' in message
            
        finally:
            if os.path.exists(tmp_path):
                os.unlink(tmp_path)
