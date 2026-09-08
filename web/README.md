# DICOM Medical Image Processing - Web Interface

## Quick Start

### Access the Application

1. Make sure XAMPP is running (Apache and MySQL)
2. Open your browser and go to:
   ```
   http://localhost/traitement_d'image/web/
   ```

### Features Available

- **Dashboard**: View statistics and system status
- **Import DICOM**: Upload DICOM files to the database
- **Browse Images**: Search and filter imported images
- **Database**: View database information and tables

### Database Configuration

The application automatically creates:
- Database: `dicom_medical_images`
- Table: `dicom_images` with all necessary fields and indexes

Default MySQL credentials:
- Host: localhost
- User: root
- Password: (empty)
- Port: 3306

### File Upload

Uploaded DICOM files are stored in: `uploads/dicom/`

### Testing the Application

1. Go to the Import section
2. Upload sample DICOM files (.dcm or .dicom)
3. View imported files in the Browse section
4. Check statistics on the Dashboard

## Full Python Application

To run the full PyQt5 desktop application with all image processing features:

1. Install Python 3.11+
2. Install dependencies: `pip install -r requirements.txt`
3. Run: `python main.py`

The desktop application includes:
- Advanced image visualization with zoom
- Histogram operations
- Spatial filters
- Edge detection
- Morphological operations
- Segmentation
- 3D reconstruction
- Image compression

## Support

For issues or questions, check the main README.md in the project root.
