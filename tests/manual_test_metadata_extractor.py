"""
Manual test script for MetadataExtractor class
This can be run directly without pytest to verify functionality
"""

import os
import sys
import tempfile

# Add parent directory to path
sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

import pydicom
from pydicom.dataset import Dataset, FileDataset
import numpy as np

from src.database.metadata_extractor import MetadataExtractor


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


def test_extract_metadata():
    """Test extracting metadata from valid DICOM file"""
    print("Test 1: Extract metadata from valid DICOM file...")
    
    with tempfile.NamedTemporaryFile(suffix='.dcm', delete=False) as tmp:
        tmp_path = tmp.name
    
    try:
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
        
        metadata = MetadataExtractor.extract_metadata(tmp_path)
        
        assert metadata['study_date'] == '20240115', "Study date mismatch"
        assert metadata['modality'] == 'CT', "Modality mismatch"
        assert metadata['series_description'] == 'Chest CT', "Series description mismatch"
        assert metadata['series_number'] == 1, "Series number mismatch"
        assert metadata['dimensions'] == (512, 512), "Dimensions mismatch"
        assert metadata['slice_thickness'] == 5.0, "Slice thickness mismatch"
        assert metadata['pixel_spacing'] == (0.5, 0.5), "Pixel spacing mismatch"
        assert metadata['window_center'] == 40.0, "Window center mismatch"
        assert metadata['window_width'] == 400.0, "Window width mismatch"
        assert len(metadata['patient_id']) == 16, "Patient ID should be 16 chars"
        assert metadata['patient_id'] != 'PATIENT001', "Patient ID should be anonymized"
        
        print("✓ Test 1 passed!")
        return True
        
    finally:
        if os.path.exists(tmp_path):
            os.unlink(tmp_path)


def test_anonymize_patient_id():
    """Test patient ID anonymization"""
    print("\nTest 2: Patient ID anonymization...")
    
    patient_id = 'PATIENT123'
    anonymized = MetadataExtractor.anonymize_patient_id(patient_id)
    
    assert len(anonymized) == 16, "Anonymized ID should be 16 characters"
    assert anonymized != patient_id, "Anonymized ID should differ from original"
    
    # Test deterministic behavior
    anonymized2 = MetadataExtractor.anonymize_patient_id(patient_id)
    assert anonymized == anonymized2, "Anonymization should be deterministic"
    
    # Test different inputs produce different outputs
    different_id = 'PATIENT456'
    anonymized_different = MetadataExtractor.anonymize_patient_id(different_id)
    assert anonymized != anonymized_different, "Different inputs should produce different outputs"
    
    print("✓ Test 2 passed!")
    return True


def test_validate_metadata():
    """Test metadata validation"""
    print("\nTest 3: Metadata validation...")
    
    # Valid metadata
    valid_metadata = {
        'patient_id': 'abc123def456',
        'study_date': '20240115',
        'modality': 'CT',
        'dimensions': (512, 512)
    }
    assert MetadataExtractor.validate_metadata(valid_metadata) is True, "Valid metadata should pass"
    
    # Invalid study date
    invalid_date = valid_metadata.copy()
    invalid_date['study_date'] = '2024-01-15'
    assert MetadataExtractor.validate_metadata(invalid_date) is False, "Invalid date format should fail"
    
    # Invalid modality
    invalid_modality = valid_metadata.copy()
    invalid_modality['modality'] = 'INVALID'
    assert MetadataExtractor.validate_metadata(invalid_modality) is False, "Invalid modality should fail"
    
    # Invalid dimensions
    invalid_dims = valid_metadata.copy()
    invalid_dims['dimensions'] = (-512, 512)
    assert MetadataExtractor.validate_metadata(invalid_dims) is False, "Negative dimensions should fail"
    
    print("✓ Test 3 passed!")
    return True


def test_validate_study_date():
    """Test study date validation"""
    print("\nTest 4: Study date validation...")
    
    # Valid dates
    assert MetadataExtractor._validate_study_date('20240115') is True
    assert MetadataExtractor._validate_study_date('19900101') is True
    assert MetadataExtractor._validate_study_date('20991231') is True
    
    # Invalid dates
    assert MetadataExtractor._validate_study_date('2024-01-15') is False  # Wrong format
    assert MetadataExtractor._validate_study_date('20240230') is False  # Feb 30
    assert MetadataExtractor._validate_study_date('20241301') is False  # Month 13
    assert MetadataExtractor._validate_study_date('20240001') is False  # Day 0
    
    print("✓ Test 4 passed!")
    return True


def test_validate_modality():
    """Test modality validation"""
    print("\nTest 5: Modality validation...")
    
    # Valid modalities
    assert MetadataExtractor._validate_modality('CT') is True
    assert MetadataExtractor._validate_modality('MR') is True
    assert MetadataExtractor._validate_modality('CR') is True
    assert MetadataExtractor._validate_modality('DX') is True
    
    # Invalid modalities
    assert MetadataExtractor._validate_modality('INVALID') is False
    assert MetadataExtractor._validate_modality('ct') is False  # Case sensitive
    assert MetadataExtractor._validate_modality('') is False
    
    print("✓ Test 5 passed!")
    return True


def main():
    """Run all tests"""
    print("=" * 60)
    print("Running MetadataExtractor Manual Tests")
    print("=" * 60)
    
    tests = [
        test_extract_metadata,
        test_anonymize_patient_id,
        test_validate_metadata,
        test_validate_study_date,
        test_validate_modality
    ]
    
    passed = 0
    failed = 0
    
    for test in tests:
        try:
            if test():
                passed += 1
        except Exception as e:
            print(f"✗ Test failed with error: {e}")
            failed += 1
    
    print("\n" + "=" * 60)
    print(f"Results: {passed} passed, {failed} failed")
    print("=" * 60)
    
    return failed == 0


if __name__ == "__main__":
    success = main()
    sys.exit(0 if success else 1)
