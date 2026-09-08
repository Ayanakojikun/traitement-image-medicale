-- Seed DICOM Database with Sample Data
USE dicom_medical_images;

-- Patient 1 - CT Scans
INSERT INTO dicom_images (patient_id, study_date, modality, series_description, series_number, image_width, image_height, slice_thickness, pixel_spacing_x, pixel_spacing_y, window_center, window_width, file_path) VALUES
('a1b2c3d4e5f6g7h8', '20240115', 'CT', 'Brain without contrast', 1, 512, 512, 2.5, 0.5, 0.5, 40, 80, 'uploads/dicom/ct_brain_001.dcm'),
('a1b2c3d4e5f6g7h8', '20240115', 'CT', 'Brain without contrast', 2, 512, 512, 2.5, 0.5, 0.5, 40, 80, 'uploads/dicom/ct_brain_002.dcm'),
('a1b2c3d4e5f6g7h8', '20240220', 'CT', 'Chest CT Angio', 1, 512, 512, 1.25, 0.7, 0.7, 50, 350, 'uploads/dicom/ct_chest_001.dcm'),
('a1b2c3d4e5f6g7h8', '20240220', 'CT', 'Abdomen/Pelvis with contrast', 2, 512, 512, 3.0, 0.8, 0.8, 60, 400, 'uploads/dicom/ct_abdomen_001.dcm');

-- Patient 2 - MRI Scans
INSERT INTO dicom_images (patient_id, study_date, modality, series_description, series_number, image_width, image_height, slice_thickness, pixel_spacing_x, pixel_spacing_y, window_center, window_width, file_path) VALUES
('b2c3d4e5f6g7h8i9', '20240305', 'MR', 'Brain MRI T1', 1, 256, 256, 5.0, 1.0, 1.0, 300, 600, 'uploads/dicom/mri_brain_t1_001.dcm'),
('b2c3d4e5f6g7h8i9', '20240305', 'MR', 'Brain MRI T2', 2, 256, 256, 5.0, 1.0, 1.0, 350, 700, 'uploads/dicom/mri_brain_t2_001.dcm'),
('b2c3d4e5f6g7h8i9', '20240412', 'MR', 'Knee MRI', 1, 256, 256, 3.0, 0.5, 0.5, 250, 500, 'uploads/dicom/mri_knee_001.dcm'),
('b2c3d4e5f6g7h8i9', '20240412', 'MR', 'Knee MRI', 2, 256, 256, 3.0, 0.5, 0.5, 250, 500, 'uploads/dicom/mri_knee_002.dcm');

-- Patient 3 - X-Ray (CR/DX)
INSERT INTO dicom_images (patient_id, study_date, modality, series_description, series_number, image_width, image_height, slice_thickness, pixel_spacing_x, pixel_spacing_y, window_center, window_width, file_path) VALUES
('c3d4e5f6g7h8i9j0', '20240518', 'CR', 'Chest PA', 1, 2048, 2048, NULL, 0.15, 0.15, 200, 2000, 'uploads/dicom/xray_chest_pa_001.dcm'),
('c3d4e5f6g7h8i9j0', '20240518', 'CR', 'Chest Lateral', 2, 2048, 2048, NULL, 0.15, 0.15, 200, 2000, 'uploads/dicom/xray_chest_lat_001.dcm'),
('c3d4e5f6g7h8i9j0', '20240625', 'DX', 'Hand AP', 1, 2048, 2048, NULL, 0.1, 0.1, 150, 1500, 'uploads/dicom/xray_hand_001.dcm');

-- Patient 4 - Ultrasound
INSERT INTO dicom_images (patient_id, study_date, modality, series_description, series_number, image_width, image_height, slice_thickness, pixel_spacing_x, pixel_spacing_y, window_center, window_width, file_path) VALUES
('d4e5f6g7h8i9j0k1', '20240710', 'US', 'Abdomen Ultrasound', 1, 640, 480, NULL, 0.2, 0.2, 128, 256, 'uploads/dicom/us_abdomen_001.dcm'),
('d4e5f6g7h8i9j0k1', '20240710', 'US', 'Abdomen Ultrasound', 2, 640, 480, NULL, 0.2, 0.2, 128, 256, 'uploads/dicom/us_abdomen_002.dcm'),
('d4e5f6g7h8i9j0k1', '20240815', 'US', 'Thyroid Ultrasound', 1, 640, 480, NULL, 0.15, 0.15, 128, 256, 'uploads/dicom/us_thyroid_001.dcm');

-- Patient 5 - Mixed Modalities
INSERT INTO dicom_images (patient_id, study_date, modality, series_description, series_number, image_width, image_height, slice_thickness, pixel_spacing_x, pixel_spacing_y, window_center, window_width, file_path) VALUES
('e5f6g7h8i9j0k1l2', '20240920', 'CT', 'Spine CT', 1, 512, 512, 1.5, 0.6, 0.6, 45, 300, 'uploads/dicom/ct_spine_001.dcm'),
('e5f6g7h8i9j0k1l2', '20240920', 'CT', 'Spine CT', 2, 512, 512, 1.5, 0.6, 0.6, 45, 300, 'uploads/dicom/ct_spine_002.dcm'),
('e5f6g7h8i9j0k1l2', '20241105', 'MR', 'Lumbar Spine MRI', 1, 256, 256, 4.0, 0.9, 0.9, 280, 560, 'uploads/dicom/mri_spine_001.dcm'),
('e5f6g7h8i9j0k1l2', '20241105', 'MR', 'Lumbar Spine MRI', 2, 256, 256, 4.0, 0.9, 0.9, 280, 560, 'uploads/dicom/mri_spine_002.dcm'),
('e5f6g7h8i9j0k1l2', '20241220', 'PT', 'Whole Body PET/CT', 1, 128, 128, 5.0, 4.0, 4.0, 400, 800, 'uploads/dicom/pet_wholebody_001.dcm');

-- Additional recent studies
INSERT INTO dicom_images (patient_id, study_date, modality, series_description, series_number, image_width, image_height, slice_thickness, pixel_spacing_x, pixel_spacing_y, window_center, window_width, file_path) VALUES
('a1b2c3d4e5f6g7h8', '20250110', 'CT', 'Chest CT Angio', 1, 512, 512, 1.0, 0.6, 0.6, 50, 350, 'uploads/dicom/ct_chest_recent_001.dcm'),
('b2c3d4e5f6g7h8i9', '20250125', 'MR', 'Brain MRI T1', 1, 256, 256, 5.0, 1.0, 1.0, 300, 600, 'uploads/dicom/mri_brain_recent_001.dcm'),
('c3d4e5f6g7h8i9j0', '20250205', 'CR', 'Chest PA', 1, 2048, 2048, NULL, 0.15, 0.15, 200, 2000, 'uploads/dicom/xray_chest_recent_001.dcm'),
('d4e5f6g7h8i9j0k1', '20250215', 'US', 'Cardiac Echo', 1, 640, 480, NULL, 0.2, 0.2, 128, 256, 'uploads/dicom/us_cardiac_001.dcm'),
('e5f6g7h8i9j0k1l2', '20250220', 'NM', 'Bone Scan', 1, 256, 256, NULL, 2.0, 2.0, 200, 400, 'uploads/dicom/nm_bone_001.dcm');

-- Summary: 25 DICOM images across 5 patients with various modalities
SELECT 'Database seeded successfully!' as Status,
       COUNT(*) as TotalImages,
       COUNT(DISTINCT patient_id) as TotalPatients,
       COUNT(DISTINCT modality) as TotalModalities
FROM dicom_images;
