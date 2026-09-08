"""
Manual test script for DICOMImporter class
This can be run directly without pytest to verify functionality
"""

import os
import sys
import tempfile
import time

# Add parent directory to path
sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

import pydicom
from pydicom.dataset import Dataset, FileDataset
import numpy as np

from src.database.dicom_importer import DICOMImporter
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


def test_import_file_success():
    """Test successful import with valid DICOM file"""
    print("Test 1: Import valid DICOM file...")
    
    # Create temporary database
    with tempfile.NamedTemporaryFile(suffix='.db', delete=False) as tmp_db:
        db_path = tmp_db.name
    
    with tempfile.NamedTemporaryFile(suffix='.dcm', delete=False) as tmp_dcm:
        dcm_path = tmp_dcm.name
    
    try:
        # Setup database
        connection_string = f'sqlite:///{db_path}'
        db_manager = DatabaseManager(connection_string, backend='sqlite')
        db_manager.create_schema()
        
        # Create importer
        importer = DICOMImporter(db_manager)
        
        # Create test DICOM file
        create_test_dicom(
            dcm_path,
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
        success, message = importer.import_file(dcm_path)
        
        assert success is True, f"Import should succeed, got: {message}"
        assert 'Successfully imported' in message, "Success message should be present"
        assert 'record_id=' in message, "Record ID should be in message"
        
        # Verify record was inserted
        records = db_manager.query_images()
        assert len(records) == 1, "Should have exactly one record"
        assert records[0]['modality'] == 'CT', "Modality should be CT"
        assert records[0]['study_date'] == '20240115', "Study date should match"
        
        db_manager.close()
        print("✓ Test 1 passed!")
        return True
        
    finally:
        if os.path.exists(db_path):
            os.unlink(db_path)
        if os.path.exists(dcm_path):
            os.unlink(dcm_path)


def test_import_file_not_found():
    """Test error handling for non-existent file"""
    print("\nTest 2: Import non-existent file...")
    
    # Create temporary database
    with tempfile.NamedTemporaryFile(suffix='.db', delete=False) as tmp_db:
        db_path = tmp_db.name
    
    try:
        # Setup database
        connection_string = f'sqlite:///{db_path}'
        db_manager = DatabaseManager(connection_string, backend='sqlite')
        db_manager.create_schema()
        
        # Create importer
        importer = DICOMImporter(db_manager)
        
        # Try to import non-existent file
        success, message = importer.import_file('/nonexistent/file.dcm')
        
        assert success is False, "Import should fail for non-existent file"
        assert 'File not found' in message, "Error message should indicate file not found"
        
        db_manager.close()
        print("✓ Test 2 passed!")
        return True
        
    finally:
        if os.path.exists(db_path):
            os.unlink(db_path)


def test_import_file_invalid_dicom():
    """Test error handling for non-DICOM file"""
    print("\nTest 3: Import non-DICOM file...")
    
    # Create temporary database
    with tempfile.NamedTemporaryFile(suffix='.db', delete=False) as tmp_db:
        db_path = tmp_db.name
    
    with tempfile.NamedTemporaryFile(suffix='.txt', delete=False) as tmp_txt:
        tmp_txt.write(b'This is not a DICOM file')
        txt_path = tmp_txt.name
    
    try:
        # Setup database
        connection_string = f'sqlite:///{db_path}'
        db_manager = DatabaseManager(connection_string, backend='sqlite')
        db_manager.create_schema()
        
        # Create importer
        importer = DICOMImporter(db_manager)
        
        # Try to import non-DICOM file
        success, message = importer.import_file(txt_path)
        
        assert success is False, "Import should fail for non-DICOM file"
        assert 'Invalid DICOM file' in message, "Error message should indicate invalid DICOM"
        
        db_manager.close()
        print("✓ Test 3 passed!")
        return True
        
    finally:
        if os.path.exists(db_path):
            os.unlink(db_path)
        if os.path.exists(txt_path):
            os.unlink(txt_path)


def test_import_file_duplicate_update():
    """Test duplicate file update behavior"""
    print("\nTest 4: Import duplicate file (update behavior)...")
    
    # Create temporary database
    with tempfile.NamedTemporaryFile(suffix='.db', delete=False) as tmp_db:
        db_path = tmp_db.name
    
    with tempfile.NamedTemporaryFile(suffix='.dcm', delete=False) as tmp_dcm:
        dcm_path = tmp_dcm.name
    
    try:
        # Setup database
        connection_string = f'sqlite:///{db_path}'
        db_manager = DatabaseManager(connection_string, backend='sqlite')
        db_manager.create_schema()
        
        # Create importer
        importer = DICOMImporter(db_manager)
        
        # Create test DICOM file
        create_test_dicom(
            dcm_path,
            PatientID='PATIENT002',
            StudyDate='20240116',
            Modality='MR',
            SeriesDescription='Brain MRI',
            SeriesNumber=1,
            Rows=256,
            Columns=256
        )
        
        # Import file first time
        success1, message1 = importer.import_file(dcm_path)
        assert success1 is True, "First import should succeed"
        
        # Verify one record exists
        records = db_manager.query_images()
        assert len(records) == 1, "Should have exactly one record after first import"
        first_timestamp = records[0]['import_timestamp']
        
        # Wait a bit to ensure timestamp difference
        time.sleep(0.2)
        
        # Import same file again
        success2, message2 = importer.import_file(dcm_path)
        assert success2 is True, "Second import should succeed"
        
        # Verify still only one record exists (updated, not duplicated)
        records = db_manager.query_images()
        assert len(records) == 1, "Should still have exactly one record after duplicate import"
        second_timestamp = records[0]['import_timestamp']
        
        # Verify timestamp was updated
        assert second_timestamp > first_timestamp, "Timestamp should be updated on duplicate import"
        
        db_manager.close()
        print("✓ Test 4 passed!")
        return True
        
    finally:
        if os.path.exists(db_path):
            os.unlink(db_path)
        if os.path.exists(dcm_path):
            os.unlink(dcm_path)


def test_import_file_performance():
    """Test performance requirement (<500ms for <100MB files)"""
    print("\nTest 5: Import performance (<500ms for <100MB files)...")
    
    # Create temporary database
    with tempfile.NamedTemporaryFile(suffix='.db', delete=False) as tmp_db:
        db_path = tmp_db.name
    
    with tempfile.NamedTemporaryFile(suffix='.dcm', delete=False) as tmp_dcm:
        dcm_path = tmp_dcm.name
    
    try:
        # Setup database
        connection_string = f'sqlite:///{db_path}'
        db_manager = DatabaseManager(connection_string, backend='sqlite')
        db_manager.create_schema()
        
        # Create importer
        importer = DICOMImporter(db_manager)
        
        # Create test DICOM file (small file, well under 100MB)
        create_test_dicom(
            dcm_path,
            PatientID='PATIENT003',
            StudyDate='20240117',
            Modality='CT',
            SeriesDescription='Performance Test',
            SeriesNumber=1,
            Rows=512,
            Columns=512
        )
        
        # Verify file size is under 100MB
        file_size = os.path.getsize(dcm_path)
        assert file_size < 100 * 1024 * 1024, "Test file should be under 100MB"
        
        # Measure import time
        start_time = time.time()
        success, message = importer.import_file(dcm_path)
        elapsed_time = time.time() - start_time
        
        assert success is True, "Import should succeed"
        assert elapsed_time < 0.5, f"Import took {elapsed_time:.3f}s, exceeds 500ms requirement"
        
        db_manager.close()
        print(f"✓ Test 5 passed! (Import time: {elapsed_time:.3f}s)")
        return True
        
    finally:
        if os.path.exists(db_path):
            os.unlink(db_path)
        if os.path.exists(dcm_path):
            os.unlink(dcm_path)


def test_import_file_invalid_metadata():
    """Test error handling for DICOM file with invalid metadata"""
    print("\nTest 6: Import DICOM file with invalid metadata...")
    
    # Create temporary database
    with tempfile.NamedTemporaryFile(suffix='.db', delete=False) as tmp_db:
        db_path = tmp_db.name
    
    with tempfile.NamedTemporaryFile(suffix='.dcm', delete=False) as tmp_dcm:
        dcm_path = tmp_dcm.name
    
    try:
        # Setup database
        connection_string = f'sqlite:///{db_path}'
        db_manager = DatabaseManager(connection_string, backend='sqlite')
        db_manager.create_schema()
        
        # Create importer
        importer = DICOMImporter(db_manager)
        
        # Create test DICOM file with invalid modality
        create_test_dicom(
            dcm_path,
            PatientID='PATIENT004',
            StudyDate='20240118',
            Modality='INVALID',  # Invalid modality code
            SeriesDescription='Invalid Test',
            SeriesNumber=1,
            Rows=512,
            Columns=512
        )
        
        # Try to import file
        success, message = importer.import_file(dcm_path)
        
        assert success is False, "Import should fail for invalid metadata"
        assert 'Invalid metadata' in message, "Error message should indicate invalid metadata"
        
        db_manager.close()
        print("✓ Test 6 passed!")
        return True
        
    finally:
        if os.path.exists(db_path):
            os.unlink(db_path)
        if os.path.exists(dcm_path):
            os.unlink(dcm_path)


def main():
    """Run all tests"""
    print("=" * 60)
    print("Running DICOMImporter Manual Tests")
    print("=" * 60)
    
    tests = [
        test_import_file_success,
        test_import_file_not_found,
        test_import_file_invalid_dicom,
        test_import_file_duplicate_update,
        test_import_file_performance,
        test_import_file_invalid_metadata
    ]
    
    passed = 0
    failed = 0
    
    for test in tests:
        try:
            if test():
                passed += 1
        except Exception as e:
            print(f"✗ Test failed with error: {e}")
            import traceback
            traceback.print_exc()
            failed += 1
    
    print("\n" + "=" * 60)
    print(f"Results: {passed} passed, {failed} failed")
    print("=" * 60)
    
    return failed == 0


if __name__ == "__main__":
    success = main()
    sys.exit(0 if success else 1)
