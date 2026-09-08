"""
Unit tests for MetadataExtractor class
"""

import os
import tempfile
from datetime import datetime

import pytest
import pydicom
from pydicom.dataset import Dataset, FileDataset

from src.database.metadata_extractor import MetadataExtractor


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
    import numpy as np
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


class TestMetadataExtractor:
    """Test suite for MetadataExtractor class"""
    
    def test_extract_metadata_valid_file(self):
        """Test extracting metadata from valid DICOM file with all tags"""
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
            
            # Extract metadata
            metadata = MetadataExtractor.extract_metadata(tmp_path)
            
            # Verify required fields
            assert 'patient_id' in metadata
            assert metadata['study_date'] == '20240115'
            assert metadata['modality'] == 'CT'
            assert metadata['series_description'] == 'Chest CT'
            assert metadata['series_number'] == 1
            assert metadata['dimensions'] == (512, 512)
            
            # Verify optional fields
            assert metadata['slice_thickness'] == 5.0
            assert metadata['pixel_spacing'] == (0.5, 0.5)
            assert metadata['window_center'] == 40.0
            assert metadata['window_width'] == 400.0
            
            # Verify file path is absolute
            assert os.path.isabs(metadata['file_path'])
            
            # Verify patient ID is anonymized (not original)
            assert metadata['patient_id'] != 'PATIENT001'
            assert len(metadata['patient_id']) == 16
            
        finally:
            if os.path.exists(tmp_path):
                os.unlink(tmp_path)
    
    def test_extract_metadata_missing_optional_tags(self):
        """Test extracting metadata from DICOM file with missing optional tags"""
        with tempfile.NamedTemporaryFile(suffix='.dcm', delete=False) as tmp:
            tmp_path = tmp.name
        
        try:
            # Create test DICOM file without optional tags
            create_test_dicom(
                tmp_path,
                PatientID='PATIENT002',
                StudyDate='20240116',
                Modality='MR',
                SeriesDescription='Brain MRI',
                SeriesNumber=2,
                Rows=256,
                Columns=256
                # No SliceThickness, PixelSpacing, WindowCenter, WindowWidth
            )
            
            # Extract metadata
            metadata = MetadataExtractor.extract_metadata(tmp_path)
            
            # Verify required fields are present
            assert metadata['study_date'] == '20240116'
            assert metadata['modality'] == 'MR'
            assert metadata['dimensions'] == (256, 256)
            
            # Verify optional fields are None
            assert metadata['slice_thickness'] is None
            assert metadata['pixel_spacing'] is None
            assert metadata['window_center'] is None
            assert metadata['window_width'] is None
            
        finally:
            if os.path.exists(tmp_path):
                os.unlink(tmp_path)
    
    def test_extract_metadata_file_not_found(self):
        """Test error handling when file doesn't exist"""
        with pytest.raises(FileNotFoundError):
            MetadataExtractor.extract_metadata('/nonexistent/file.dcm')
    
    def test_extract_metadata_invalid_dicom(self):
        """Test error handling for non-DICOM file"""
        with tempfile.NamedTemporaryFile(suffix='.txt', delete=False) as tmp:
            tmp.write(b'This is not a DICOM file')
            tmp_path = tmp.name
        
        try:
            with pytest.raises(Exception):  # InvalidDicomError
                MetadataExtractor.extract_metadata(tmp_path)
        finally:
            if os.path.exists(tmp_path):
                os.unlink(tmp_path)
    
    def test_anonymize_patient_id(self):
        """Test patient ID anonymization"""
        patient_id = 'PATIENT123'
        anonymized = MetadataExtractor.anonymize_patient_id(patient_id)
        
        # Verify anonymized ID is 16 characters
        assert len(anonymized) == 16
        
        # Verify it's different from original
        assert anonymized != patient_id
        
        # Verify it's deterministic (same input produces same output)
        anonymized2 = MetadataExtractor.anonymize_patient_id(patient_id)
        assert anonymized == anonymized2
        
        # Verify different inputs produce different outputs
        different_id = 'PATIENT456'
        anonymized_different = MetadataExtractor.anonymize_patient_id(different_id)
        assert anonymized != anonymized_different
    
    def test_validate_metadata_valid(self):
        """Test metadata validation with valid data"""
        metadata = {
            'patient_id': 'abc123def456',
            'study_date': '20240115',
            'modality': 'CT',
            'series_description': 'Test',
            'series_number': 1,
            'dimensions': (512, 512),
            'slice_thickness': 5.0,
            'pixel_spacing': (0.5, 0.5),
            'window_center': 40.0,
            'window_width': 400.0,
            'file_path': '/path/to/file.dcm'
        }
        
        assert MetadataExtractor.validate_metadata(metadata) is True
    
    def test_validate_metadata_invalid_study_date(self):
        """Test metadata validation with invalid study date"""
        # Invalid format (not 8 digits)
        metadata = {
            'study_date': '2024-01-15',
            'modality': 'CT',
            'dimensions': (512, 512)
        }
        assert MetadataExtractor.validate_metadata(metadata) is False
        
        # Invalid date (month 13)
        metadata['study_date'] = '20241315'
        assert MetadataExtractor.validate_metadata(metadata) is False
        
        # Invalid date (day 32)
        metadata['study_date'] = '20240132'
        assert MetadataExtractor.validate_metadata(metadata) is False
    
    def test_validate_metadata_invalid_modality(self):
        """Test metadata validation with invalid modality"""
        metadata = {
            'study_date': '20240115',
            'modality': 'INVALID',
            'dimensions': (512, 512)
        }
        assert MetadataExtractor.validate_metadata(metadata) is False
    
    def test_validate_metadata_invalid_dimensions(self):
        """Test metadata validation with invalid dimensions"""
        # Negative dimensions
        metadata = {
            'study_date': '20240115',
            'modality': 'CT',
            'dimensions': (-512, 512)
        }
        assert MetadataExtractor.validate_metadata(metadata) is False
        
        # Zero dimensions
        metadata['dimensions'] = (0, 512)
        assert MetadataExtractor.validate_metadata(metadata) is False
        
        # Non-integer dimensions
        metadata['dimensions'] = (512.5, 512)
        assert MetadataExtractor.validate_metadata(metadata) is False
        
        # Wrong format (not tuple)
        metadata['dimensions'] = [512, 512]
        assert MetadataExtractor.validate_metadata(metadata) is False
    
    def test_validate_study_date_valid(self):
        """Test study date validation with valid dates"""
        assert MetadataExtractor._validate_study_date('20240115') is True
        assert MetadataExtractor._validate_study_date('19900101') is True
        assert MetadataExtractor._validate_study_date('20991231') is True
    
    def test_validate_study_date_invalid(self):
        """Test study date validation with invalid dates"""
        # Wrong length
        assert MetadataExtractor._validate_study_date('2024115') is False
        assert MetadataExtractor._validate_study_date('202401155') is False
        
        # Non-numeric
        assert MetadataExtractor._validate_study_date('2024-01-15') is False
        assert MetadataExtractor._validate_study_date('abcdefgh') is False
        
        # Invalid calendar dates
        assert MetadataExtractor._validate_study_date('20240230') is False  # Feb 30
        assert MetadataExtractor._validate_study_date('20241301') is False  # Month 13
        assert MetadataExtractor._validate_study_date('20240001') is False  # Day 0
    
    def test_validate_modality_valid(self):
        """Test modality validation with valid codes"""
        assert MetadataExtractor._validate_modality('CT') is True
        assert MetadataExtractor._validate_modality('MR') is True
        assert MetadataExtractor._validate_modality('CR') is True
        assert MetadataExtractor._validate_modality('DX') is True
        assert MetadataExtractor._validate_modality('US') is True
    
    def test_validate_modality_invalid(self):
        """Test modality validation with invalid codes"""
        assert MetadataExtractor._validate_modality('INVALID') is False
        assert MetadataExtractor._validate_modality('ct') is False  # Case sensitive
        assert MetadataExtractor._validate_modality('') is False
