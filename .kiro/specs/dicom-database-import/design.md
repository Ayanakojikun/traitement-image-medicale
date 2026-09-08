# Design Document: DICOM Database Import

## Overview

This feature extends the existing medical image processing application by adding SQL database capabilities for DICOM metadata storage and retrieval. The system will integrate with the existing `DICOMLoader` class in `src/dicom_loader.py` to provide persistent, queryable storage of DICOM metadata while maintaining file references for image processing workflows.

The design introduces a database layer that sits between the DICOM file system and the processing pipeline, enabling efficient querying, batch operations, and data integrity validation. The system supports multiple SQL backends (SQLite, PostgreSQL, MySQL) and maintains compatibility with the existing in-memory `DICOMDatabase` structure.

Key design goals:
- Seamless integration with existing DICOM loading infrastructure
- Support for single file and batch directory imports
- Efficient metadata extraction and storage with HIPAA-compliant anonymization
- Robust error handling and transaction management
- Query interface for clinical criteria filtering
- Export capabilities for downstream processing

## Architecture

### System Components

```mermaid
graph TB
    A[DICOM Files] --> B[Metadata_Extractor]
    B --> C[DICOM_Importer]
    C --> D[Database_Manager]
    D --> E[(SQL Database)]
    F[Batch_Processor] --> C
    G[Query Interface] --> D
    D --> H[Export Module]
    H --> I[Existing DICOM Pipeline]
    
    style E fill:#e1f5ff
    style D fill:#ffe1e1
    style C fill:#e1ffe1
```

### Component Responsibilities

**Metadata_Extractor**
- Parses DICOM tags using pydicom library
- Extracts required fields: Patient_Identifier, study date, modality, series description, dimensions
- Extracts optional fields: slice thickness, pixel spacing, window center/width
- Anonymizes patient identifiers for HIPAA compliance
- Provides default values for missing tags with logging

**DICOM_Importer**
- Coordinates single file import operations
- Validates file paths and DICOM format
- Handles duplicate detection and updates
- Enforces performance requirements (500ms for <100MB files)
- Integrates with Database_Manager for persistence

**Batch_Processor**
- Recursively scans directories for DICOM files
- Manages parallel/sequential import operations
- Tracks success/failure counts
- Provides progress reporting (every 10 files)
- Continues processing on individual failures
- Targets 100 files/minute throughput

**Database_Manager**
- Manages database connections and connection pooling
- Creates and validates schema
- Executes CRUD operations with transaction support
- Implements query interface with filtering and sorting
- Handles multiple database backends (SQLite, PostgreSQL, MySQL)
- Manages reconnection logic with exponential backoff

**Query Interface**
- Provides filtering by Patient_Identifier, date range, modality, series description
- Returns sorted results (by study date)
- Validates query results against filesystem
- Enforces performance requirements (100ms for 10K records)

**Export Module**
- Generates CSV exports with proper escaping
- Provides file path lists compatible with existing DICOMLoader
- Supports absolute and relative path configurations

### Integration with Existing Code

The design maintains backward compatibility with the existing `DICOMLoader` and `DICOMDatabase` classes:

- `DICOMLoader.load_dicom()` remains the primary method for loading pixel data
- New `Database_Manager` provides persistent storage alternative to in-memory `DICOMDatabase`
- Metadata format matches existing dictionary structure from `DICOMLoader.load_dicom()`
- Query results return file paths compatible with `DICOMLoader.load_series()`

## Components and Interfaces

### Database Schema

```sql
CREATE TABLE dicom_images (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    patient_id VARCHAR(64) NOT NULL,
    study_date VARCHAR(8) NOT NULL,
    modality VARCHAR(16) NOT NULL,
    series_description TEXT,
    series_number INTEGER,
    image_width INTEGER,
    image_height INTEGER,
    slice_thickness REAL,
    pixel_spacing_x REAL,
    pixel_spacing_y REAL,
    window_center REAL,
    window_width REAL,
    file_path TEXT NOT NULL,
    import_timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(patient_id, study_date, series_number)
);

CREATE INDEX idx_patient_id ON dicom_images(patient_id);
CREATE INDEX idx_study_date ON dicom_images(study_date);
CREATE INDEX idx_modality ON dicom_images(modality);
```

### Class Interfaces

#### Metadata_Extractor

```python
class MetadataExtractor:
    """Extracts and validates DICOM metadata for database storage"""
    
    @staticmethod
    def extract_metadata(filepath: str) -> Dict[str, Any]:
        """
        Extract metadata from DICOM file
        
        Args:
            filepath: Path to DICOM file
            
        Returns:
            Dictionary with keys: patient_id, study_date, modality,
            series_description, series_number, dimensions, slice_thickness,
            pixel_spacing, window_center, window_width
            
        Raises:
            FileNotFoundError: If file doesn't exist
            InvalidDICOMError: If file is not valid DICOM format
        """
        pass
    
    @staticmethod
    def anonymize_patient_id(patient_id: str) -> str:
        """
        Anonymize patient identifier using SHA-256 hash
        
        Args:
            patient_id: Original patient identifier
            
        Returns:
            Anonymized identifier (first 16 chars of SHA-256 hash)
        """
        pass
    
    @staticmethod
    def validate_metadata(metadata: Dict[str, Any]) -> bool:
        """
        Validate metadata conforms to DICOM standards
        
        Args:
            metadata: Extracted metadata dictionary
            
        Returns:
            True if valid, False otherwise
        """
        pass
```

#### Database_Manager

```python
class DatabaseManager:
    """Manages SQL database operations for DICOM metadata"""
    
    def __init__(self, connection_string: str, backend: str = 'sqlite'):
        """
        Initialize database manager
        
        Args:
            connection_string: Database connection string
            backend: Database type ('sqlite', 'postgresql', 'mysql')
        """
        pass
    
    def create_schema(self) -> bool:
        """
        Create database schema if it doesn't exist
        
        Returns:
            True if schema created or already exists
        """
        pass
    
    def insert_image_record(self, metadata: Dict[str, Any]) -> int:
        """
        Insert or update image record
        
        Args:
            metadata: Metadata dictionary from MetadataExtractor
            
        Returns:
            Record ID of inserted/updated record
            
        Raises:
            DatabaseError: If transaction fails
        """
        pass
    
    def query_images(self, 
                     patient_id: Optional[str] = None,
                     date_range: Optional[Tuple[str, str]] = None,
                     modality: Optional[str] = None,
                     series_description: Optional[str] = None) -> List[Dict]:
        """
        Query images by criteria
        
        Args:
            patient_id: Filter by patient ID
            date_range: Tuple of (start_date, end_date) in YYYYMMDD format
            modality: Filter by modality code
            series_description: Filter by series description (partial match)
            
        Returns:
            List of matching records sorted by study_date
        """
        pass
    
    def export_to_csv(self, records: List[Dict], output_path: str) -> bool:
        """
        Export records to CSV file
        
        Args:
            records: List of image records
            output_path: Path to output CSV file
            
        Returns:
            True if export successful
        """
        pass
    
    def close(self):
        """Close database connections"""
        pass
```

#### DICOM_Importer

```python
class DICOMImporter:
    """Handles single file DICOM import operations"""
    
    def __init__(self, db_manager: DatabaseManager):
        """
        Initialize importer
        
        Args:
            db_manager: DatabaseManager instance
        """
        self.db_manager = db_manager
        self.extractor = MetadataExtractor()
    
    def import_file(self, filepath: str) -> Tuple[bool, str]:
        """
        Import single DICOM file
        
        Args:
            filepath: Path to DICOM file
            
        Returns:
            Tuple of (success: bool, message: str)
        """
        pass
```

#### Batch_Processor

```python
class BatchProcessor:
    """Handles batch directory import operations"""
    
    def __init__(self, db_manager: DatabaseManager):
        """
        Initialize batch processor
        
        Args:
            db_manager: DatabaseManager instance
        """
        self.db_manager = db_manager
        self.importer = DICOMImporter(db_manager)
    
    def import_directory(self, 
                        directory: str,
                        progress_callback: Optional[Callable] = None) -> Dict[str, int]:
        """
        Import all DICOM files from directory recursively
        
        Args:
            directory: Root directory path
            progress_callback: Optional callback function(current, total)
            
        Returns:
            Dictionary with keys: 'total', 'success', 'failed'
        """
        pass
```

## Data Models

### Image_Record

Represents a single DICOM image entry in the database:

```python
@dataclass
class ImageRecord:
    """Database record for DICOM image metadata"""
    id: Optional[int]
    patient_id: str
    study_date: str  # YYYYMMDD format
    modality: str  # DICOM modality code (CT, MR, CR, DX, etc.)
    series_description: Optional[str]
    series_number: Optional[int]
    image_width: int
    image_height: int
    slice_thickness: Optional[float]
    pixel_spacing_x: Optional[float]
    pixel_spacing_y: Optional[float]
    window_center: Optional[float]
    window_width: Optional[float]
    file_path: str
    import_timestamp: datetime
```

### Metadata Dictionary Format

The metadata dictionary returned by `MetadataExtractor.extract_metadata()` follows this structure:

```python
{
    'patient_id': str,           # Anonymized patient identifier
    'study_date': str,           # YYYYMMDD format
    'modality': str,             # CT, MR, CR, DX, etc.
    'series_description': str,   # Human-readable series description
    'series_number': int,        # Series number within study
    'dimensions': (int, int),    # (width, height)
    'slice_thickness': float,    # mm
    'pixel_spacing': (float, float),  # (x, y) in mm
    'window_center': float,      # Display window center
    'window_width': float,       # Display window width
    'file_path': str            # Absolute path to DICOM file
}
```

### Database Connection Configuration

```python
@dataclass
class DatabaseConfig:
    """Configuration for database connection"""
    backend: str  # 'sqlite', 'postgresql', 'mysql'
    connection_string: str
    pool_size: int = 10
    max_retries: int = 3
    retry_backoff_base: float = 2.0  # Exponential backoff base
```


## Error Handling

### Error Categories

**File System Errors**
- `FileNotFoundError`: DICOM file doesn't exist at specified path
- `PermissionError`: Insufficient permissions to read file
- `InvalidDICOMError`: File is not valid DICOM format
- Handling: Return descriptive error message, log error, continue batch processing

**Database Errors**
- `ConnectionError`: Cannot connect to database
- `SchemaError`: Schema incompatibility detected
- `TransactionError`: Database transaction failed
- `IntegrityError`: Unique constraint violation
- Handling: Rollback transaction, attempt reconnection with exponential backoff, return error to caller

**Validation Errors**
- `InvalidDateError`: Study date not in YYYYMMDD format
- `InvalidModalityError`: Modality code not recognized
- `MissingRequiredFieldError`: Required DICOM tag missing
- Handling: Use default values where possible, log warning, reject record if critical field missing

**Performance Errors**
- `TimeoutError`: Operation exceeded time limit
- Handling: Log warning, continue processing, report in batch summary

### Error Recovery Strategies

**Connection Loss Recovery**
```python
def reconnect_with_backoff(self, max_retries: int = 3) -> bool:
    """
    Attempt reconnection with exponential backoff
    
    Backoff schedule: 2^0, 2^1, 2^2 seconds (1s, 2s, 4s)
    """
    for attempt in range(max_retries):
        try:
            self.connection = self._create_connection()
            return True
        except ConnectionError:
            if attempt < max_retries - 1:
                time.sleep(2 ** attempt)
    return False
```

**Transaction Rollback**
All database write operations use transactions:
```python
try:
    with self.connection.begin():
        # Insert/update operations
        self.connection.execute(insert_query, params)
except Exception as e:
    # Transaction automatically rolled back
    logger.error(f"Transaction failed: {e}")
    raise DatabaseError(f"Failed to insert record: {e}")
```

**Batch Processing Resilience**
Individual file failures don't stop batch processing:
```python
for filepath in files:
    try:
        self.importer.import_file(filepath)
        success_count += 1
    except Exception as e:
        logger.error(f"Failed to import {filepath}: {e}")
        failed_count += 1
        # Continue with next file
```

### Logging Strategy

**Log Levels**
- `ERROR`: Database connection failures, transaction rollbacks, critical errors
- `WARNING`: Missing DICOM tags, validation failures with defaults applied
- `INFO`: Batch processing progress, schema creation, successful imports
- `DEBUG`: Individual file processing details, query execution times

**Log Format**
```
[TIMESTAMP] [LEVEL] [COMPONENT] Message
[2024-01-15 10:30:45] [INFO] [BatchProcessor] Processing 150 files from /data/patient001
[2024-01-15 10:30:46] [WARNING] [MetadataExtractor] Missing SliceThickness tag in file001.dcm, using default 1.0
[2024-01-15 10:30:50] [ERROR] [DatabaseManager] Connection lost, attempting reconnection (attempt 1/3)
```

## Testing Strategy

### Overview

The testing strategy employs both unit tests and property-based tests to ensure comprehensive coverage. Unit tests validate specific examples and edge cases, while property-based tests verify universal properties across randomized inputs.

### Unit Testing Approach

**Test Framework**: pytest with fixtures for database setup/teardown

**Test Categories**:

1. **Metadata Extraction Tests**
   - Valid DICOM file with all tags present
   - DICOM file with missing optional tags (use defaults)
   - DICOM file with missing required tags (error handling)
   - Non-DICOM file (error detection)
   - Patient ID anonymization correctness

2. **Database Operations Tests**
   - Schema creation on empty database
   - Schema validation on existing database
   - Single record insertion
   - Duplicate record update (same patient_id, study_date, series_number)
   - Transaction rollback on error
   - Query with various filter combinations
   - CSV export with special characters

3. **Import Tests**
   - Single file import success
   - Single file import with invalid path
   - Single file import with non-DICOM file
   - Batch import with mixed valid/invalid files
   - Batch import progress reporting
   - Performance test: single file <500ms for <100MB
   - Performance test: batch processing >100 files/minute

4. **Connection Management Tests**
   - Connection to SQLite, PostgreSQL, MySQL
   - Reconnection after connection loss
   - Connection pool behavior
   - Proper connection cleanup on shutdown

5. **Integration Tests**
   - End-to-end: import → query → export → load with DICOMLoader
   - Compatibility with existing DICOMLoader.load_dicom()
   - File path resolution (absolute vs relative)

### Property-Based Testing Approach

**Test Framework**: Hypothesis (Python property-based testing library)

**Configuration**: Minimum 100 iterations per property test

**Property Test Structure**:
```python
from hypothesis import given, strategies as st

@given(st.text(), st.integers(min_value=1, max_value=9999))
def test_property_name(param1, param2):
    """
    Feature: dicom-database-import, Property X: [property text]
    """
    # Test implementation
    pass
```

**Custom Generators**:
- `dicom_metadata_generator`: Generates valid metadata dictionaries
- `dicom_file_generator`: Creates temporary DICOM files with random metadata
- `study_date_generator`: Generates valid YYYYMMDD dates
- `modality_generator`: Generates valid DICOM modality codes (CT, MR, CR, DX, etc.)
- `file_path_generator`: Generates valid file paths

**Property Tests** (detailed in Correctness Properties section):
Each correctness property from the requirements will be implemented as a property-based test with appropriate generators and assertions.

### Test Data Management

**Fixtures**:
- `temp_database`: Creates temporary SQLite database for each test
- `sample_dicom_files`: Generates set of valid DICOM files in temp directory
- `db_manager`: Initialized DatabaseManager with test database
- `populated_database`: Database pre-populated with known test records

**Cleanup**:
- All temporary files and databases removed after test completion
- Connection pools properly closed
- No test data persists between test runs

### Coverage Goals

- Line coverage: >90%
- Branch coverage: >85%
- Critical paths (import, query, transaction handling): 100%


## Correctness Properties

A property is a characteristic or behavior that should hold true across all valid executions of a system—essentially, a formal statement about what the system should do. Properties serve as the bridge between human-readable specifications and machine-verifiable correctness guarantees.

### Property 1: Round-Trip Metadata Integrity

*For any* valid DICOM file, extracting metadata, storing it in the database, and retrieving it SHALL produce metadata values equivalent to the original DICOM tags (within the defined schema fields: patient_id, study_date, modality, series_description, series_number, dimensions, slice_thickness, pixel_spacing, window_center, window_width).

**Validates: Requirements 2.1, 2.2, 2.5**

**Rationale**: This is a comprehensive round-trip property that validates the entire metadata pipeline. It subsumes individual field extraction tests (2.1, 2.2) by verifying that all fields survive the extract → store → retrieve cycle. This is the most critical property for data integrity.

### Property 2: Import Idempotence

*For any* DICOM file, importing the same file multiple times SHALL result in exactly one Image_Record in the database with the most recent import timestamp, where uniqueness is determined by the combination of patient_id, study_date, and series_number.

**Validates: Requirements 1.3, 3.4**

**Rationale**: This property ensures that duplicate imports don't create multiple records. It validates both the unique constraint enforcement (1.3) and the update behavior (3.4). The property holds regardless of how many times a file is imported.

### Property 3: Schema Creation Idempotence

*For any* database state, calling create_schema() multiple times SHALL result in a valid schema without errors or modifications after the first call, and the schema SHALL contain all required tables, indexes, and constraints.

**Validates: Requirements 1.4**

**Rationale**: This property ensures that schema initialization is safe to call multiple times, which is important for application startup and deployment scenarios.

### Property 4: Patient ID Anonymization Consistency

*For any* patient identifier string, the anonymization function SHALL produce the same anonymized output when called multiple times with the same input, and the output SHALL be different from the input (unless the input is already anonymized).

**Validates: Requirements 2.4**

**Rationale**: This property ensures that anonymization is deterministic (same input → same output) and effective (output differs from input). This is critical for HIPAA compliance and data consistency.

### Property 5: Batch Import Completeness

*For any* directory containing N DICOM files (including subdirectories), batch import SHALL process exactly N files and report success_count + failure_count = N, where each file is attempted exactly once.

**Validates: Requirements 4.1, 4.2**

**Rationale**: This property ensures complete directory traversal and accurate accounting. It validates both the recursive scanning (4.1) and the counting logic (4.2).

### Property 6: Batch Import Resilience

*For any* batch import operation containing both valid and invalid files, the failure of individual file imports SHALL NOT prevent the processing of remaining files, and all valid files SHALL be successfully imported.

**Validates: Requirements 4.3**

**Rationale**: This property ensures that batch operations are resilient to individual failures, which is critical for processing large datasets with potentially corrupted or invalid files.

### Property 7: Progress Reporting Accuracy

*For any* batch import operation processing N files with progress reporting enabled, the progress callback SHALL be invoked at intervals of 10 files (or at completion if N < 10), and the sum of reported progress values SHALL equal N.

**Validates: Requirements 4.5**

**Rationale**: This property ensures that progress reporting is accurate and consistent, which is important for user experience and monitoring long-running operations.

### Property 8: Query Result Sorting

*For any* database query (regardless of filter criteria), the returned Image_Records SHALL be sorted by study_date in ascending order, such that for any two consecutive records r1 and r2, r1.study_date <= r2.study_date.

**Validates: Requirements 5.2**

**Rationale**: This property ensures consistent query result ordering, which is important for reproducibility and user expectations.

### Property 9: Query Result File Existence

*For any* database query that returns Image_Records, every file_path in the results SHALL reference a file that exists on the filesystem at the time of the query.

**Validates: Requirements 5.5**

**Rationale**: This property ensures referential integrity between database records and the filesystem. It validates that the database doesn't contain orphaned references to deleted files.

### Property 10: Insert File Existence Validation

*For any* attempt to insert an Image_Record, if the referenced file_path does not exist on the filesystem, the insert operation SHALL fail with an appropriate error.

**Validates: Requirements 6.1**

**Rationale**: This property prevents the creation of orphaned records at insertion time. While Property 9 validates query results, this property ensures bad data never enters the database.

### Property 11: Transaction Atomicity

*For any* import operation, either the complete Image_Record is inserted with all metadata fields populated, or no database changes occur (all-or-nothing). If any error occurs during the transaction, all changes SHALL be rolled back and the database SHALL return to its pre-transaction state.

**Validates: Requirements 6.2, 6.3**

**Rationale**: This property ensures ACID compliance for database operations. It combines the atomicity requirement (6.2) and rollback behavior (6.3) into a single comprehensive property.

### Property 12: Study Date Format Validation

*For any* study_date value in an Image_Record, the value SHALL match the DICOM date format YYYYMMDD (8 digits representing a valid calendar date), and invalid dates SHALL be rejected before insertion.

**Validates: Requirements 6.4**

**Rationale**: This property ensures data quality by validating date formats conform to DICOM standards.

### Property 13: Modality Code Validation

*For any* modality value in an Image_Record, the value SHALL be a valid DICOM modality code from the standard set (CT, MR, CR, DX, MG, US, PT, NM, etc.), and invalid codes SHALL be rejected before insertion.

**Validates: Requirements 6.5**

**Rationale**: This property ensures that modality values conform to DICOM standards, enabling reliable filtering and categorization.

### Property 14: DICOMLoader Integration Compatibility

*For any* query result containing file paths, those paths SHALL be loadable by the existing DICOMLoader.load_dicom() method without modification, producing valid image data and metadata.

**Validates: Requirements 7.1**

**Rationale**: This property ensures seamless integration with the existing DICOM processing pipeline. It validates that the database layer doesn't break compatibility with downstream components.

### Property 15: CSV Export Completeness and Formatting

*For any* set of Image_Records exported to CSV, the output SHALL include a header row with all metadata field names, each record SHALL appear as a row with all fields present, and special characters (quotes, commas, newlines) SHALL be properly escaped according to CSV RFC 4180.

**Validates: Requirements 7.2, 7.3**

**Rationale**: This property ensures that CSV exports are complete and properly formatted, enabling reliable data exchange with external tools.

### Property 16: Export Path Format Consistency

*For any* exported file path, the path SHALL be either an absolute path or a path relative to the configured base directory, and the format SHALL be consistent across all paths in a single export operation.

**Validates: Requirements 7.4**

**Rationale**: This property ensures that exported paths are usable and consistent, preventing path resolution errors in downstream processing.

### Property 17: Connection Retry with Exponential Backoff

*For any* database connection loss, the Database_Manager SHALL attempt reconnection up to 3 times with exponential backoff delays (2^0, 2^1, 2^2 seconds), and SHALL only fail after all retry attempts are exhausted.

**Validates: Requirements 8.2**

**Rationale**: This property ensures robust error recovery from transient connection failures, improving system reliability in production environments.

