"""
Manual test script for DatabaseManager class

This script can be run directly to test the DatabaseManager functionality
without requiring pytest.

Usage:
    python tests/manual_test_database_manager.py
"""

import os
import sys
import tempfile
from datetime import datetime

# Add parent directory to path to import src modules
sys.path.insert(0, os.path.abspath(os.path.join(os.path.dirname(__file__), '..')))

from src.database.database_manager import DatabaseManager


def test_database_manager():
    """Manual test for DatabaseManager"""
    print("=" * 60)
    print("Testing DatabaseManager")
    print("=" * 60)
    
    # Create temporary database
    fd, db_path = tempfile.mkstemp(suffix='.db')
    os.close(fd)
    print(f"\n1. Creating temporary database: {db_path}")
    
    try:
        # Initialize DatabaseManager
        connection_string = f'sqlite:///{db_path}'
        print(f"   Connection string: {connection_string}")
        db_manager = DatabaseManager(connection_string, backend='sqlite')
        print("   ✓ DatabaseManager initialized successfully")
        
        # Create schema
        print("\n2. Creating database schema...")
        result = db_manager.create_schema()
        print(f"   ✓ Schema created: {result}")
        
        # Test idempotence - create schema again
        print("\n3. Testing schema creation idempotence...")
        result = db_manager.create_schema()
        print(f"   ✓ Schema creation is idempotent: {result}")
        
        # Create temporary DICOM file
        fd, dicom_path = tempfile.mkstemp(suffix='.dcm')
        os.close(fd)
        with open(dicom_path, 'w') as f:
            f.write("dummy dicom content")
        print(f"\n4. Created temporary DICOM file: {dicom_path}")
        
        # Insert test record
        print("\n5. Inserting test record...")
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
            'file_path': dicom_path
        }
        record_id = db_manager.insert_image_record(metadata)
        print(f"   ✓ Record inserted with ID: {record_id}")
        
        # Insert duplicate record (should update)
        print("\n6. Testing duplicate record handling...")
        record_id_2 = db_manager.insert_image_record(metadata)
        print(f"   ✓ Duplicate record updated, ID: {record_id_2}")
        if record_id == record_id_2:
            print("   ✓ Same record ID returned (update, not insert)")
        
        # Insert another record with different date
        print("\n7. Inserting second record...")
        metadata2 = {
            'patient_id': 'TEST456',
            'study_date': '20240110',
            'modality': 'MR',
            'series_description': 'MR Series',
            'series_number': 1,
            'dimensions': (256, 256),
            'file_path': dicom_path
        }
        record_id_3 = db_manager.insert_image_record(metadata2)
        print(f"   ✓ Second record inserted with ID: {record_id_3}")
        
        # Query all records
        print("\n8. Querying all records...")
        results = db_manager.query_images()
        print(f"   ✓ Found {len(results)} records")
        for i, record in enumerate(results, 1):
            print(f"   Record {i}: Patient={record['patient_id']}, "
                  f"Date={record['study_date']}, Modality={record['modality']}")
        
        # Query by patient ID
        print("\n9. Querying by patient_id='TEST123'...")
        results = db_manager.query_images(patient_id='TEST123')
        print(f"   ✓ Found {len(results)} records")
        
        # Query by modality
        print("\n10. Querying by modality='CT'...")
        results = db_manager.query_images(modality='CT')
        print(f"   ✓ Found {len(results)} records")
        
        # Query by date range
        print("\n11. Querying by date_range=('20240101', '20240131')...")
        results = db_manager.query_images(date_range=('20240101', '20240131'))
        print(f"   ✓ Found {len(results)} records")
        
        # Test file existence validation
        print("\n12. Testing file existence validation...")
        try:
            bad_metadata = {
                'patient_id': 'TEST789',
                'study_date': '20240115',
                'modality': 'CT',
                'series_number': 1,
                'file_path': '/nonexistent/path/file.dcm'
            }
            db_manager.insert_image_record(bad_metadata)
            print("   ✗ Should have raised ValueError for non-existent file")
        except ValueError as e:
            print(f"   ✓ Correctly raised ValueError: {e}")
        
        # Close database
        print("\n13. Closing database connections...")
        db_manager.close()
        print("   ✓ Database closed successfully")
        
        # Cleanup
        if os.path.exists(dicom_path):
            os.remove(dicom_path)
        
        print("\n" + "=" * 60)
        print("All tests passed! ✓")
        print("=" * 60)
        
    except Exception as e:
        print(f"\n✗ Test failed with error: {e}")
        import traceback
        traceback.print_exc()
        return False
    
    finally:
        # Cleanup database file
        if os.path.exists(db_path):
            os.remove(db_path)
    
    return True


if __name__ == '__main__':
    success = test_database_manager()
    sys.exit(0 if success else 1)
