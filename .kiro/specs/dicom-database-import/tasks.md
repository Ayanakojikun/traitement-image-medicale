# Implementation Plan: DICOM Database Import

## Overview

This implementation plan breaks down the DICOM database import feature into discrete coding tasks. The feature adds SQL database capabilities for DICOM metadata storage and retrieval, integrating with the existing `src/dicom_loader.py` module. The implementation follows a bottom-up approach: core utilities first, then database layer, then import functionality, and finally integration and testing.

The plan includes 17 property-based tests corresponding to the correctness properties defined in the design document. These tests validate universal behaviors across randomized inputs and are marked as optional sub-tasks.

## Tasks

- [x] 1. Set up project structure and dependencies
  - Create `src/database/` directory for database-related modules
  - Create `tests/` directory structure for unit and property tests
  - Add required dependencies to requirements.txt: `pydicom`, `sqlalchemy`, `hypothesis`, `pytest`, `psycopg2-binary`, `pymysql`
  - Create `src/database/__init__.py` to expose main classes
  - _Requirements: All (foundational setup)_

- [-] 2. Implement MetadataExtractor class
  - [x] 2.1 Create `src/database/metadata_extractor.py` with MetadataExtractor class
    - Implement `extract_metadata()` method to parse DICOM tags using pydicom
    - Extract required fields: PatientID, StudyDate, Modality, SeriesDescription, SeriesNumber
    - Extract optional fields: SliceThickness, PixelSpacing, WindowCenter, WindowWidth
    - Extract image dimensions from pixel array shape
    - Handle missing tags with default values and logging
    - Return metadata dictionary matching design specification
    - _Requirements: 2.1, 2.2, 2.3_
  
  - [x] 2.2 Implement patient ID anonymization
    - Implement `anonymize_patient_id()` static method using SHA-256 hash
    - Return first 16 characters of hash for anonymized identifier
    - _Requirements: 2.4_
  
  - [x] 2.3 Implement metadata validation
    - Implement `validate_metadata()` static method
    - Validate study_date format (YYYYMMDD with valid calendar date)
    - Validate modality against DICOM standard codes (CT, MR, CR, DX, MG, US, PT, NM, XA, RF, etc.)
    - Validate dimensions are positive integers
    - _Requirements: 6.4, 6.5_
  
  - [ ] 2.4 Write property test for patient ID anonymization consistency
    - **Property 4: Patient ID Anonymization Consistency**
    - **Validates: Requirements 2.4**
    - Generate random patient ID strings, verify same input produces same output
    - Verify output differs from input (unless already anonymized)
  
  - [ ] 2.5 Write property test for round-trip metadata integrity
    - **Property 1: Round-Trip Metadata Integrity**
    - **Validates: Requirements 2.1, 2.2, 2.5**
    - Generate temporary DICOM files with random metadata
    - Extract metadata, verify all fields match original DICOM tags

- [-] 3. Implement DatabaseManager class
  - [x] 3.1 Create `src/database/database_manager.py` with DatabaseManager class
    - Implement `__init__()` with connection string and backend parameter
    - Support SQLite, PostgreSQL, and MySQL backends using SQLAlchemy
    - Implement connection pooling with max 10 connections
    - _Requirements: 8.1, 8.5_
  
  - [x] 3.2 Implement schema creation and validation
    - Implement `create_schema()` method to create dicom_images table
    - Create indexes on patient_id, study_date, and modality fields
    - Add unique constraint on (patient_id, study_date, series_number)
    - Verify schema compatibility if already exists (idempotent operation)
    - _Requirements: 1.1, 1.2, 1.3, 1.4_
  
  - [x] 3.3 Implement database insert operations with transactions
    - Implement `insert_image_record()` method with transaction support
    - Validate file_path exists on filesystem before insert
    - Handle duplicate records by updating existing record with new timestamp
    - Implement automatic rollback on transaction failure
    - _Requirements: 3.4, 6.1, 6.2, 6.3_
  
  - [x] 3.4 Implement query interface
    - Implement `query_images()` method with optional filters
    - Support filtering by patient_id, date_range, modality, series_description
    - Return results sorted by study_date in ascending order
    - Validate returned file paths exist on filesystem
    - _Requirements: 5.1, 5.2, 5.3, 5.5_
  
  - [x] 3.5 Implement connection management and error recovery
    - Implement `reconnect_with_backoff()` private method
    - Use exponential backoff: 2^0, 2^1, 2^2 seconds (max 3 retries)
    - Implement `close()` method for proper connection cleanup
    - _Requirements: 8.2, 8.3, 8.4_
  
  - [ ] 3.6 Write property test for schema creation idempotence
    - **Property 3: Schema Creation Idempotence**
    - **Validates: Requirements 1.4**
    - Call create_schema() multiple times, verify no errors and schema remains valid
  
  - [ ] 3.7 Write property test for import idempotence
    - **Property 2: Import Idempotence**
    - **Validates: Requirements 1.3, 3.4**
    - Import same DICOM file multiple times, verify exactly one record exists
    - Verify timestamp is updated to most recent import
  
  - [ ] 3.8 Write property test for transaction atomicity
    - **Property 11: Transaction Atomicity**
    - **Validates: Requirements 6.2, 6.3**
    - Simulate transaction failures, verify database returns to pre-transaction state
    - Verify partial inserts are rolled back completely
  
  - [ ] 3.9 Write property test for query result sorting
    - **Property 8: Query Result Sorting**
    - **Validates: Requirements 5.2**
    - Insert records with random study dates, query and verify ascending order
  
  - [ ] 3.10 Write property test for query result file existence
    - **Property 9: Query Result File Existence**
    - **Validates: Requirements 5.5**
    - Query database, verify all returned file paths exist on filesystem
  
  - [ ] 3.11 Write property test for insert file existence validation
    - **Property 10: Insert File Existence Validation**
    - **Validates: Requirements 6.1**
    - Attempt to insert records with non-existent file paths, verify rejection
  
  - [ ] 3.12 Write property test for study date format validation
    - **Property 12: Study Date Format Validation**
    - **Validates: Requirements 6.4**
    - Generate invalid date formats, verify rejection before insertion
  
  - [ ] 3.13 Write property test for modality code validation
    - **Property 13: Modality Code Validation**
    - **Validates: Requirements 6.5**
    - Generate invalid modality codes, verify rejection before insertion
  
  - [ ] 3.14 Write property test for connection retry with exponential backoff
    - **Property 17: Connection Retry with Exponential Backoff**
    - **Validates: Requirements 8.2**
    - Simulate connection loss, verify 3 retry attempts with correct backoff timing

- [x] 4. Implement DICOMImporter class
  - [x] 4.1 Create `src/database/dicom_importer.py` with DICOMImporter class
    - Implement `__init__()` accepting DatabaseManager instance
    - Initialize MetadataExtractor instance
    - _Requirements: 3.1_
  
  - [x] 4.2 Implement single file import
    - Implement `import_file()` method returning (success, message) tuple
    - Validate file path exists, return error if not found
    - Validate file is DICOM format using pydicom, return error if invalid
    - Extract metadata using MetadataExtractor
    - Insert record using DatabaseManager
    - Ensure operation completes within 500ms for files under 100MB
    - _Requirements: 3.1, 3.2, 3.3, 3.5_
  
  - [x] 4.3 Write unit tests for single file import
    - Test successful import with valid DICOM file
    - Test error handling for non-existent file path
    - Test error handling for non-DICOM file
    - Test duplicate file update behavior
    - Test performance requirement (<500ms for <100MB files)

- [x] 5. Checkpoint - Ensure all tests pass
  - Run all unit tests and property tests implemented so far
  - Verify database schema creation works for SQLite, PostgreSQL, MySQL
  - Verify metadata extraction handles missing tags correctly
  - Ask the user if questions arise

- [-] 6. Implement BatchProcessor class
  - [x] 6.1 Create `src/database/batch_processor.py` with BatchProcessor class
    - Implement `__init__()` accepting DatabaseManager instance
    - Initialize DICOMImporter instance
    - _Requirements: 4.1_
  
  - [x] 6.2 Implement batch directory import
    - Implement `import_directory()` method with progress callback support
    - Recursively scan directory for DICOM files using os.walk()
    - Process each file using DICOMImporter.import_file()
    - Track success and failure counts
    - Continue processing on individual file failures with error logging
    - Invoke progress callback every 10 files
    - Return dictionary with 'total', 'success', 'failed' counts
    - Target throughput of 100 files per minute
    - _Requirements: 4.1, 4.2, 4.3, 4.4, 4.5_
  
  - [ ] 6.3 Write property test for batch import completeness
    - **Property 5: Batch Import Completeness**
    - **Validates: Requirements 4.1, 4.2**
    - Create directory with N DICOM files, verify success + failed = N
  
  - [ ] 6.4 Write property test for batch import resilience
    - **Property 6: Batch Import Resilience**
    - **Validates: Requirements 4.3**
    - Create directory with mix of valid and invalid files
    - Verify all valid files imported despite invalid file failures
  
  - [ ] 6.5 Write property test for progress reporting accuracy
    - **Property 7: Progress Reporting Accuracy**
    - **Validates: Requirements 4.5**
    - Process N files, verify progress callback invoked at correct intervals
    - Verify sum of progress values equals N
  
  - [-] 6.6 Write unit tests for batch processing
    - Test batch import with all valid files
    - Test batch import with mixed valid/invalid files
    - Test progress callback invocation
    - Test performance requirement (>100 files/minute)

- [ ] 7. Implement export functionality
  - [ ] 7.1 Add CSV export method to DatabaseManager
    - Implement `export_to_csv()` method in DatabaseManager class
    - Write CSV header row with all metadata field names
    - Write each record as CSV row with proper escaping per RFC 4180
    - Handle special characters: quotes, commas, newlines
    - _Requirements: 7.2, 7.3_
  
  - [ ] 7.2 Implement file path formatting for export
    - Add configuration option for base directory path
    - Support absolute and relative path formats
    - Ensure consistent path format within single export
    - Ensure paths are compatible with existing DICOMLoader
    - _Requirements: 7.1, 7.4_
  
  - [ ] 7.3 Write property test for CSV export completeness
    - **Property 15: CSV Export Completeness and Formatting**
    - **Validates: Requirements 7.2, 7.3**
    - Export random records to CSV, verify header and all fields present
    - Verify special characters properly escaped
  
  - [ ] 7.4 Write property test for export path format consistency
    - **Property 16: Export Path Format Consistency**
    - **Validates: Requirements 7.4**
    - Export records, verify all paths are absolute or all relative
    - Verify format consistency within single export
  
  - [ ] 7.5 Write unit tests for export functionality
    - Test CSV export with various metadata values
    - Test special character escaping (quotes, commas, newlines)
    - Test absolute vs relative path configuration

- [ ] 8. Integration with existing DICOMLoader
  - [ ] 8.1 Create integration module `src/database/dicom_integration.py`
    - Create helper function to convert query results to DICOMLoader-compatible format
    - Ensure file paths work with DICOMLoader.load_dicom() method
    - Ensure metadata format matches existing DICOMLoader dictionary structure
    - _Requirements: 7.1_
  
  - [ ] 8.2 Write property test for DICOMLoader integration compatibility
    - **Property 14: DICOMLoader Integration Compatibility**
    - **Validates: Requirements 7.1**
    - Query database for file paths, load with DICOMLoader.load_dicom()
    - Verify successful loading and valid image data returned
  
  - [ ] 8.3 Write integration tests
    - Test end-to-end flow: import → query → export → load with DICOMLoader
    - Test compatibility with existing DICOMLoader.load_series() method
    - Test file path resolution (absolute vs relative)

- [ ] 9. Create command-line interface
  - [ ] 9.1 Create `src/database/cli.py` with argparse-based CLI
    - Add command: `import-file <filepath>` for single file import
    - Add command: `import-dir <directory>` for batch import
    - Add command: `query` with optional filters (patient_id, date_range, modality)
    - Add command: `export <output.csv>` to export query results
    - Add command: `init-db` to create database schema
    - Support database connection string via --db-url argument
    - Support database backend selection via --backend argument
    - _Requirements: All (user interface)_
  
  - [ ] 9.2 Add logging configuration
    - Configure logging with appropriate levels (ERROR, WARNING, INFO, DEBUG)
    - Log to both console and file (dicom_import.log)
    - Use format: [TIMESTAMP] [LEVEL] [COMPONENT] Message
    - _Requirements: All (observability)_

- [ ] 10. Create configuration file support
  - [ ] 10.1 Create `src/database/config.py` with configuration management
    - Support loading configuration from YAML or JSON file
    - Include database connection settings (backend, connection_string, pool_size)
    - Include default values for missing tags
    - Include base directory for relative path resolution
    - Include performance tuning parameters (batch size, timeout values)
    - _Requirements: 7.4, 8.1, 8.5_
  
  - [ ] 10.2 Create example configuration file
    - Create `config.example.yaml` with documented configuration options
    - Include examples for SQLite, PostgreSQL, and MySQL connections
    - Document all configuration parameters

- [ ] 11. Final checkpoint - Comprehensive testing
  - Run full test suite (unit tests and property tests)
  - Test with all three database backends (SQLite, PostgreSQL, MySQL)
  - Test with real DICOM files from different modalities (CT, MR, CR, DX)
  - Verify performance requirements met (500ms single import, 100 files/min batch)
  - Verify query performance (<100ms for 10K records)
  - Test error recovery scenarios (connection loss, transaction failures)
  - Ensure all tests pass, ask the user if questions arise

- [ ] 12. Documentation and examples
  - [ ] 12.1 Create README.md for database module
    - Document installation and setup instructions
    - Document CLI usage with examples
    - Document Python API usage with code examples
    - Document configuration file format
    - Document supported database backends and connection strings
    - _Requirements: All (documentation)_
  
  - [ ] 12.2 Create example scripts
    - Create `examples/basic_import.py` demonstrating single file import
    - Create `examples/batch_import.py` demonstrating directory import
    - Create `examples/query_and_export.py` demonstrating query and CSV export
    - Create `examples/integration_with_loader.py` demonstrating DICOMLoader integration

## Notes

- Tasks marked with `*` are optional and can be skipped for faster MVP delivery
- All property tests use Hypothesis library with minimum 100 iterations
- Each task references specific requirements for traceability
- Implementation uses Python with SQLAlchemy for database abstraction
- Property tests validate universal correctness properties across randomized inputs
- Unit tests validate specific examples and edge cases
- Checkpoints ensure incremental validation and user feedback opportunities
- The feature integrates with existing `src/dicom_loader.py` without breaking changes
