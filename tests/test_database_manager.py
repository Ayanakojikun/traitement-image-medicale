"""
Unit tests for DatabaseManager class
"""

import pytest
import os
import tempfile
from datetime import datetime
from src.database.database_manager import DatabaseManager


class TestDatabaseManager:
    """Test suite for DatabaseManager class"""
    
    @pytest.fixture
    def temp_db(self):
        """Create a temporary SQLite database for testing"""
        fd, path = tempfile.mkstemp(suffix='.db')
        os.close(fd)
        connection_string = f'sqlite:///{path}'
        db_manager = DatabaseManager(connection_string, backend='sqlite')
        db_manager.create_schema()
        yield db_manager
        db_manager.close()
        if os.path.exists(path):
            os.remove(path)
    
    @pytest.fixture
    def temp_dicom_file(self):
        """Create a temporary file to simulate a DICOM file"""
        fd, path = tempfile.mkstemp(suffix='.dcm')
        os.close(fd)
        with open(path, 'w') as f:
            f.write("dummy dicom content")
        yield path
        if os.path.exists(path):
            os.remove(path)
    
    def test_init_sqlite(self):
        """Test DatabaseManager initialization with SQLite"""
        fd, path = tempfile.mkstemp(suffix='.db')
        os.close(fd)
        try:
            connection_string = f'sqlite:///{path}'
            db_manager = DatabaseManager(connection_string, backend='sqlite')
            assert db_manager.backend == 'sqlite'
            assert db_manager.engine is not None
            db_manager.close()
        finally:
            if os.path.exists(path):
                os.remove(path)
    
    def test_init_invalid_backend(self):
        """Test DatabaseManager initialization with invalid backend"""
        with pytest.raises(ValueError, match="Unsupported backend"):
            DatabaseManager('sqlite:///test.db', backend='invalid')
    
    def test_create_schema(self, temp_db):
        """Test schema creation"""
        # Schema should already be created by fixture
        # Test that calling create_schema again is idempotent
        result = temp_db.create_schema()
        assert result is True
    
    def test_insert_image_record(self, temp_db, temp_dicom_file):
        """Test inserting a new image record"""
        metadata = {
            'patient_id': 'TEST123',
            'study_date': '20240115',
            'modality': 'CT',
            'series_description': 'Test Series',
            'series_number': 1,
            'dimensions': (512, 512),
            'slice_thickness': 1.0,
            'pixel_spacing': (0.5, 0.5),
            'window_center': 40.0,
            'window_width': 400.0,
            'file_path': temp_dicom_file
        }
        
        record_id = temp_db.insert_image_record(metadata)
        assert record_id is not None
        assert isinstance(record_id, int)
    
    def test_insert_duplicate_record_updates(self, temp_db, temp_dicom_file):
        """Test that inserting duplicate record updates existing record"""
        metadata = {
            'patient_id': 'TEST123',
            'study_date': '20240115',
            'modality': 'CT',
            'series_description': 'Test Series',
            'series_number': 1,
            'dimensions': (512, 512),
            'file_path': temp_dicom_file
        }
        
        # Insert first time
        record_id_1 = temp_db.insert_image_record(metadata)
        
        # Insert again with same patient_id, study_date, series_number
        record_id_2 = temp_db.insert_image_record(metadata)
        
        # Should return same record ID (update, not insert)
        assert record_id_1 == record_id_2
    
    def test_insert_nonexistent_file_raises_error(self, temp_db):
        """Test that inserting record with non-existent file raises error"""
        metadata = {
            'patient_id': 'TEST123',
            'study_date': '20240115',
            'modality': 'CT',
            'series_number': 1,
            'file_path': '/nonexistent/path/file.dcm'
        }
        
        with pytest.raises(ValueError, match="File path does not exist"):
            temp_db.insert_image_record(metadata)
    
    def test_query_images_no_filters(self, temp_db, temp_dicom_file):
        """Test querying all images without filters"""
        # Insert test records
        metadata1 = {
            'patient_id': 'TEST123',
            'study_date': '20240115',
            'modality': 'CT',
            'series_number': 1,
            'dimensions': (512, 512),
            'file_path': temp_dicom_file
        }
        temp_db.insert_image_record(metadata1)
        
        # Query all
        results = temp_db.query_images()
        assert len(results) == 1
        assert results[0]['patient_id'] == 'TEST123'
    
    def test_query_images_by_patient_id(self, temp_db, temp_dicom_file):
        """Test querying images by patient ID"""
        # Insert test records
        metadata1 = {
            'patient_id': 'TEST123',
            'study_date': '20240115',
            'modality': 'CT',
            'series_number': 1,
            'file_path': temp_dicom_file
        }
        temp_db.insert_image_record(metadata1)
        
        # Query by patient_id
        results = temp_db.query_images(patient_id='TEST123')
        assert len(results) == 1
        assert results[0]['patient_id'] == 'TEST123'
        
        # Query non-existent patient
        results = temp_db.query_images(patient_id='NONEXISTENT')
        assert len(results) == 0
    
    def test_query_images_by_date_range(self, temp_db, temp_dicom_file):
        """Test querying images by date range"""
        metadata = {
            'patient_id': 'TEST123',
            'study_date': '20240115',
            'modality': 'CT',
            'series_number': 1,
            'file_path': temp_dicom_file
        }
        temp_db.insert_image_record(metadata)
        
        # Query within range
        results = temp_db.query_images(date_range=('20240101', '20240131'))
        assert len(results) == 1
        
        # Query outside range
        results = temp_db.query_images(date_range=('20240201', '20240228'))
        assert len(results) == 0
    
    def test_query_images_by_modality(self, temp_db, temp_dicom_file):
        """Test querying images by modality"""
        metadata = {
            'patient_id': 'TEST123',
            'study_date': '20240115',
            'modality': 'CT',
            'series_number': 1,
            'file_path': temp_dicom_file
        }
        temp_db.insert_image_record(metadata)
        
        # Query by modality
        results = temp_db.query_images(modality='CT')
        assert len(results) == 1
        
        # Query different modality
        results = temp_db.query_images(modality='MR')
        assert len(results) == 0
    
    def test_query_images_sorted_by_study_date(self, temp_db, temp_dicom_file):
        """Test that query results are sorted by study_date"""
        # Insert records with different dates
        metadata1 = {
            'patient_id': 'TEST123',
            'study_date': '20240120',
            'modality': 'CT',
            'series_number': 1,
            'file_path': temp_dicom_file
        }
        metadata2 = {
            'patient_id': 'TEST123',
            'study_date': '20240110',
            'modality': 'CT',
            'series_number': 2,
            'file_path': temp_dicom_file
        }
        metadata3 = {
            'patient_id': 'TEST123',
            'study_date': '20240115',
            'modality': 'CT',
            'series_number': 3,
            'file_path': temp_dicom_file
        }
        
        temp_db.insert_image_record(metadata1)
        temp_db.insert_image_record(metadata2)
        temp_db.insert_image_record(metadata3)
        
        # Query all
        results = temp_db.query_images()
        assert len(results) == 3
        
        # Verify ascending order
        assert results[0]['study_date'] == '20240110'
        assert results[1]['study_date'] == '20240115'
        assert results[2]['study_date'] == '20240120'
    
    def test_close(self, temp_db):
        """Test closing database connections"""
        temp_db.close()
        # Should not raise any errors


if __name__ == '__main__':
    pytest.main([__file__, '-v'])
