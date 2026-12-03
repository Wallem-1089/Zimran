<?php

declare(strict_types=1);

final class LaboratoryResultTemplateService
{
    public static function forBillableItem(?string $code, ?string $name): ?array
    {
        $key = strtoupper(trim((string)$code . ' ' . (string)$name));
        if ($key === '') return null;

        if (str_contains($key, 'FBC') || str_contains($key, 'FULL BLOOD COUNT')) {
            return self::template('Full Blood Count (FBC)', [
                ['pcv', 'PCV / HCT', '%', null, 'number'], ['haemoglobin', 'Haemoglobin / HGB', 'g/dL', null, 'number'],
                ['wbc', 'WBC', '10^9/L', null, 'number'], ['lymphocytes', 'Lymphocytes (LYM%)', '%', null, 'number'],
                ['granulocytes', 'Granulocytes (GRAN%)', '%', null, 'number'], ['mid', 'MID cells (MID%)', '%', null, 'number'],
                ['rbc', 'RBC', '10^12/L', null, 'number'], ['mcv', 'MCV', 'fL', null, 'number'],
                ['mch', 'MCH', 'pg', null, 'number'], ['mchc', 'MCHC', 'g/dL', null, 'number'],
                ['platelets', 'PLT / Platelets', '10^9/L', null, 'number'],
            ]);
        }
        if (str_contains($key, 'FULL TEST') || str_contains($key, 'FULL BODY')) {
            return self::fullBodyTemplate();
        }
        if (str_contains($key, 'TFT') || str_contains($key, 'THYROID FUNCTION')) {
            return self::template('Thyroid Function Test (TFT)', [
                ['t3', 'T3 / Triiodothyronine', 'nmol/L', '1.023 – 3.07', 'number'],
                ['t4', 'T4 / Thyroxine', 'nmol/L', '66 – 181', 'number'],
                ['tsh', 'TSH', 'mIU/L', '0.3 – 4.2', 'number'],
            ]);
        }
        if (str_contains($key, 'VI+D') || str_contains($key, 'VITAMIN D')) return self::template('Vitamin D', [['vitamin_d', 'Vitamin D', 'ng/mL', '30 – 100', 'number']]);
        if (str_contains($key, 'CALCIUM') || str_contains($key, 'SERUM CA+')) return self::template('Calcium', [['calcium', 'Calcium (Ca)', 'mg/dL', '8.5 – 10.5', 'number']]);
        if (str_contains($key, 'PHOSPHATE') || str_contains($key, 'SERUM PO4')) return self::template('Phosphate', [['phosphate', 'Phosphate (PO4)', 'mg/dL', 'Baby: 4.0 – 7.0; Adult: 2.4 – 4.9', 'number']]);
        if (str_contains($key, 'URIC ACID')) return self::template('Serum Uric Acid', [['uric_acid', 'Serum Uric Acid', 'mg/dL', 'Male: 3.4 – 8.0; Female: 3.3 – 7.3; Children: 1.8 – 7.6', 'number']]);
        if (str_contains($key, 'SERUM PROTEIN + DIFF')) return self::template('Serum Protein with Differential', [['total_protein', 'Total Protein', 'g/dL', '6.0 – 8.3', 'number'], ['albumin', 'Albumin', 'g/dL', 'Laboratory-specific', 'number'], ['globulin', 'Globulin', 'g/dL', 'Laboratory-specific', 'number'], ['ag_ratio', 'Albumin / Globulin Ratio', '', 'Laboratory-specific', 'number']]);
        if (str_contains($key, 'SERUM PROTEIN')) return self::template('Serum Protein', [['serum_protein', 'Serum Protein', 'g/dL', '6.0 – 8.3', 'number']]);
        if (str_contains($key, 'MP') && !str_contains($key, 'PROFILE')) return self::template('Malaria Parasite (MP)', [['method', 'Microscopy or RDT', '', null, 'text'], ['finding', 'Finding / Plasmodium species', '', null, 'textarea']]);
        if (str_contains($key, 'WIDAL')) return self::template('Widal Reaction', [
            ['do', 'DO', 'Titre', null, 'text'], ['dh', 'DH', 'Titre', null, 'text'], ['ao', 'AO', 'Titre', null, 'text'], ['ah', 'AH', 'Titre', null, 'text'],
            ['bo', 'BO', 'Titre', null, 'text'], ['bh', 'BH', 'Titre', null, 'text'], ['co', 'CO', 'Titre', null, 'text'], ['ch', 'CH', 'Titre', null, 'text'],
            ['comment', 'Comment', '', null, 'textarea'],
        ]);
        if (str_contains($key, 'M/C/S') || str_contains($key, 'CULTURE')) return self::template('Culture and Sensitivity (M/C/S)', [
            ['sample_nature', 'Nature of Sample', '', null, 'text'], ['examination_requested', 'Examination Requested', '', null, 'textarea'],
            ['organism', 'Isolated Organism / Culture', '', null, 'textarea'], ['sensitivity', 'Sensitive Antibiotics', '', null, 'textarea'], ['resistant', 'Resistant Antibiotics', '', null, 'textarea'],
        ]);
        if (str_contains($key, 'MANTOUX')) return self::template('Mantoux', [['induration', 'Induration', 'mm', null, 'number'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'BLOOD GROUP')) return self::template('Blood Group', [['abo_rh', 'ABO / Rh Group', '', null, 'text']]);
        if (str_contains($key, 'RVS')) return self::template('Retroviral Screening (RVS)', [['result', 'Screening Result', '', null, 'text'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'HBASG') || str_contains($key, 'HEPATITIS B')) return self::template('HBsAg', [['result', 'HBsAg Result', '', null, 'text'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'HCV') || str_contains($key, 'HEPATITIS C')) return self::template('Hepatitis C (HCV)', [['result', 'HCV Result', '', null, 'text'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'E/U/CRE')) return self::template('Electrolytes, Urea and Creatinine', [
            ['urea', 'Urea', 'mg/dL', '10 – 55', 'number'], ['potassium', 'Potassium (K)', 'mmol/L', '3.5 – 5.4', 'number'], ['chloride', 'Chloride (Cl)', 'mmol/L', '96 – 106', 'number'],
            ['sodium', 'Sodium (Na)', 'mmol/L', '135 – 154', 'number'], ['bicarbonate', 'Bicarbonate (HCO3)', 'mmol/L', '23 – 33', 'number'], ['creatinine', 'Serum Creatinine', 'mg/dL', '0.7 – 1.2', 'number'],
        ]);
        if (str_contains($key, 'LFT/ALP') || str_contains($key, 'LIVER FUNCTION')) return self::template('Liver Function Test (LFT)', [
            ['alp', 'ALP', 'U/L', '9 – 35', 'number'], ['alt', 'ALT', 'U/L', 'Up to 12', 'number'], ['ast', 'AST', 'U/L', 'Up to 12', 'number'],
            ['conjugated_bilirubin', 'Conjugated / Direct Bilirubin (C.B)', 'mg/dL', '0.1 – 0.25', 'number'], ['total_bilirubin', 'Total Bilirubin (T.B)', 'mg/dL', '0.1 – 1.00', 'number'],
        ]);
        if (str_contains($key, 'LIPID PROFILE')) return self::template('Fasting Lipid Profile', [
            ['total_cholesterol', 'Total Cholesterol (T.C)', 'mg/dL', '100 – 200', 'number'], ['hdl', 'HDL', 'mg/dL', '35 – 65', 'number'], ['ldl', 'LDL', 'mg/dL', '0 – 150', 'number'], ['triglycerides', 'Triglycerides (TRIG)', 'mg/dL', '0 – 150', 'number'], ['vldl', 'VLDL', 'mg/dL', '0 – 40', 'number'],
        ]);
        if (str_contains($key, 'HBAIC') || str_contains($key, 'HBA1C')) return self::template('HbA1c', [['hba1c', 'HbA1c', '%', '4.0 – 6.0%', 'number']]);
        if (str_contains($key, 'SERUM PSA') || str_contains($key, 'PSA')) return self::template('PSA', [['psa', 'Prostate-Specific Antigen (PSA)', 'ng/mL', '0 – 4', 'number']]);
        if (str_contains($key, 'CRP')) return self::template('C-Reactive Protein (CRP)', [['crp', 'CRP', 'mg/dL', '0 – 5', 'number']]);
        if (str_contains($key, 'D-DINNER') || str_contains($key, 'D-DIMER')) return self::template('D-Dimer', [['d_dimer', 'D-Dimer', '', null, 'text']]);
        if (str_contains($key, 'PCV')) return self::template('PCV / HCT', [['pcv', 'PCV / HCT', '%', null, 'number']]);
        if (str_contains($key, 'HAEMOGLOBIN')) return self::template('Haemoglobin', [['haemoglobin', 'Haemoglobin / HGB', 'g/dL', null, 'number']]);
        if (str_contains($key, 'BILIRIBIN') || str_contains($key, 'BILIRUBIN')) return self::template('Bilirubin', [
            ['total_bilirubin', 'Total Bilirubin', 'mg/dL', 'Adult: 0.0 – 1.2; children require age-specific interval', 'number'],
            ['direct_bilirubin', 'Direct / Conjugated Bilirubin', 'mg/dL', '≥12 months: 0.0 – 0.3; infant values are age-specific', 'number'],
            ['indirect_bilirubin', 'Indirect / Unconjugated Bilirubin', 'mg/dL', 'Calculated; interpret with age-specific laboratory interval', 'number'],
        ]);
        if (str_contains($key, 'BLOOD CULT')) return self::template('Blood Culture', [
            ['sample_nature', 'Specimen / Blood Culture Set', '', null, 'text'], ['organism', 'Isolated Organism', '', 'No growth / organism identified', 'textarea'],
            ['sensitivity', 'Antimicrobial Sensitivity', '', 'Method and laboratory report', 'textarea'], ['comment', 'Comment', '', null, 'textarea'],
        ]);
        if (str_contains($key, 'BLOOD DONATION')) return self::template('Blood Donation Screening', [['donor_unit', 'Donor Unit Number', '', null, 'text'], ['abo_rh', 'ABO / Rh Group', '', null, 'text'], ['screening', 'Infectious Disease Screening', '', 'Record assay-specific results', 'textarea'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'CD4')) return self::template('CD4 Count', [
            ['absolute_count', 'Absolute CD4 Count', 'cells/µL', 'Interpret with age, clinical context, and laboratory interval', 'number'],
            ['percentage', 'CD4 Percentage', '%', 'Laboratory/analyzer-specific', 'number'], ['comment', 'Comment', '', null, 'textarea'],
        ]);
        if (str_contains($key, 'CLOTING') || str_contains($key, 'CLOTTING')) return self::template('Clotting Profile', [
            ['pt', 'Prothrombin Time (PT)', 'seconds', 'Reagent/laboratory-specific', 'number'], ['inr', 'INR', '', 'Therapeutic target is indication-specific', 'number'],
            ['aptt', 'Activated Partial Thromboplastin Time (aPTT)', 'seconds', 'Reagent/laboratory-specific', 'number'], ['fibrinogen', 'Fibrinogen', 'g/L', 'Laboratory-specific', 'number'],
        ]);
        if (str_contains($key, 'CROSS MATCH')) return self::template('Cross Matching', [
            ['patient_blood_group', 'Patient ABO / Rh', '', null, 'text'], ['donor_unit', 'Donor Unit Number', '', null, 'text'],
            ['compatibility', 'Compatibility Result', '', 'Compatible / incompatible', 'text'], ['comment', 'Comment', '', null, 'textarea'],
        ]);
        if (str_contains($key, 'ESR')) return self::template('Erythrocyte Sedimentation Rate (ESR)', [['esr', 'ESR', 'mm/hr', 'Use age- and sex-specific laboratory interval', 'number']]);
        if (str_contains($key, 'ECHO')) return self::template('Echocardiography', [
            ['measurements', '2D / M-mode Measurements', '', 'Use age-, sex-, and equipment-specific laboratory interval', 'textarea'],
            ['lv_function', 'LV Function / Ejection Fraction', '%', 'Use laboratory/cardiology protocol', 'text'],
            ['valves', 'Valve Findings', '', null, 'textarea'], ['chambers', 'Chamber Findings', '', null, 'textarea'],
            ['pericardium', 'Pericardium / Great Vessels', '', null, 'textarea'], ['impression', 'Impression', '', null, 'textarea'],
        ]);
        if (str_contains($key, 'FBS/RBS/HB') || str_contains($key, 'FBS RBS HB')) return self::template('Glucose and Haemoglobin', [
            ['fasting_glucose', 'Fasting Blood Sugar (FBS)', 'mg/dL', '70 – 99 for non-pregnant adults; laboratory protocol applies', 'number'],
            ['random_glucose', 'Random Blood Sugar (RBS)', 'mg/dL', 'Interpretive/clinical threshold; no universal reference interval', 'number'],
            ['haemoglobin', 'Haemoglobin', 'g/dL', 'Male: 13 – 18; Female: 12 – 16; laboratory interval applies', 'number'],
        ]);
        if (str_contains($key, 'FSLP')) return self::template('Fasting Lipid Profile', [
            ['total_cholesterol', 'Total Cholesterol', 'mg/dL', '100 – 200', 'number'], ['hdl', 'HDL', 'mg/dL', '35 – 65', 'number'], ['ldl', 'LDL', 'mg/dL', '0 – 150', 'number'], ['triglycerides', 'Triglycerides', 'mg/dL', '0 – 150', 'number'], ['vldl', 'VLDL', 'mg/dL', '0 – 40', 'number'],
        ]);
        if (str_contains($key, 'GENOTYPE')) return self::template('Genotype', [['method', 'Method', '', null, 'text'], ['result', 'Genotype Result', '', 'Laboratory interpretation', 'text'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'H-PYLORI')) return self::template('H. pylori', [['method', 'Method / Specimen', '', null, 'text'], ['result', 'Result', '', 'Negative / positive or quantitative laboratory result', 'text'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'HVS')) return self::template('High Vaginal Swab (HVS)', [
            ['microscopy', 'Microscopy', '', null, 'textarea'], ['organism', 'Organism Identified', '', null, 'textarea'], ['culture', 'Culture', '', 'No growth / organism identified', 'textarea'], ['sensitivity', 'Sensitivity', '', 'Method and laboratory report', 'textarea'],
        ]);
        if (str_contains($key, 'HORMONAL ASSAY')) return self::template('Hormonal Assay', [
            ['analyte', 'Analyte / Hormone', '', null, 'text'], ['result_value', 'Result', '', null, 'text'], ['unit', 'Unit', '', null, 'text'], ['reference_range', 'Reference Range', '', 'Enter analyzer-, sex-, age-, and cycle-specific interval', 'text'],
        ]);
        if (str_contains($key, 'INFERTILITY PROFILE')) return self::template('Infertility Profile', [
            ['test_component', 'Test Component', '', null, 'text'], ['result_value', 'Result', '', null, 'text'], ['unit', 'Unit', '', null, 'text'], ['reference_range', 'Reference Range', '', 'Laboratory/analyzer-specific', 'text'], ['comment', 'Comment', '', null, 'textarea'],
        ]);
        if (str_contains($key, 'KALINE PHOSPHATE')) return self::template('Alkaline Phosphatase', [['alp', 'Alkaline Phosphatase (ALP)', 'U/L', '9 – 35 as supplied in the laboratory guide; verify local age-specific interval', 'number']]);
        if (str_contains($key, 'MEDICAL REPORT')) return self::template('Medical Report', [['report', 'Report', '', null, 'textarea'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'O+ POSITIVE BLOOD') || str_contains($key, 'O- NEGATIVE BLOOD')) return self::template('Blood Unit / ABO-Rh Confirmation', [['unit_number', 'Blood Unit Number', '', null, 'text'], ['abo_rh', 'ABO / Rh Confirmation', '', null, 'text'], ['screening', 'Donor Screening Status', '', 'Laboratory screening result', 'text'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'OGTT')) return self::template('Oral Glucose Tolerance Test (OGTT)', [
            ['fasting', 'Fasting Glucose', 'mg/dL', 'Protocol- and pregnancy-specific', 'number'], ['one_hour', '1 Hour Glucose', 'mg/dL', 'Protocol- and pregnancy-specific', 'number'], ['two_hour', '2 Hour Glucose', 'mg/dL', 'Protocol- and pregnancy-specific', 'number'], ['three_hour', '3 Hour Glucose', 'mg/dL', 'Protocol- and pregnancy-specific', 'number'],
        ]);
        if (str_contains($key, 'PREGNANCY TEST')) return self::template('Pregnancy Test', [['method', 'Method / Specimen', '', null, 'text'], ['result', 'Result', '', 'Negative / positive or quantitative laboratory result', 'text'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'PT/PTTK')) return self::template('PT / PTTK', [['pt', 'Prothrombin Time (PT)', 'seconds', 'Reagent/laboratory-specific', 'number'], ['inr', 'INR', '', 'Indication-specific', 'number'], ['aptt', 'aPTT / PTTK', 'seconds', 'Reagent/laboratory-specific', 'number']]);
        if (str_contains($key, 'SCREENING')) return self::template('Screening Panel', [['test_name', 'Test / Analyte', '', null, 'text'], ['result', 'Result', '', 'Laboratory interpretation', 'text'], ['method', 'Method', '', null, 'text'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'SERUM ELECTROPHORESIS') || str_contains($key, 'M-BAND')) return self::template('Serum Protein Electrophoresis', [
            ['albumin', 'Albumin', 'g/dL', 'Laboratory-specific', 'number'], ['alpha1', 'Alpha-1 Globulin', 'g/dL', 'Laboratory-specific', 'number'], ['alpha2', 'Alpha-2 Globulin', 'g/dL', 'Laboratory-specific', 'number'], ['beta', 'Beta Globulin', 'g/dL', 'Laboratory-specific', 'number'], ['gamma', 'Gamma Globulin', 'g/dL', 'Laboratory-specific', 'number'], ['m_band', 'M-band / Monoclonal Protein', 'g/dL', 'Laboratory interpretation', 'text'], ['comment', 'Comment', '', null, 'textarea'],
        ]);
        if (str_contains($key, 'SERUM PROTEIN + DIFF')) return self::template('Serum Protein with Differential', [['total_protein', 'Total Protein', 'g/dL', '6.0 – 8.3', 'number'], ['albumin', 'Albumin', 'g/dL', 'Laboratory-specific', 'number'], ['globulin', 'Globulin', 'g/dL', 'Laboratory-specific', 'number'], ['ag_ratio', 'Albumin / Globulin Ratio', '', 'Laboratory-specific', 'number']]);
        if (str_contains($key, 'SFA')) return self::template('Semen Fluid Analysis', [
            ['volume', 'Volume', 'mL', 'WHO laboratory protocol', 'number'], ['appearance', 'Appearance', '', null, 'text'], ['liquefaction', 'Liquefaction', '', null, 'text'], ['ph', 'pH', '', 'WHO laboratory protocol', 'number'], ['concentration', 'Sperm Concentration', 'million/mL', 'WHO 6th edition laboratory reference', 'number'], ['motility', 'Progressive Motility', '%', 'WHO 6th edition laboratory reference', 'number'], ['morphology', 'Normal Morphology', '%', 'WHO 6th edition laboratory reference', 'number'], ['wbc', 'WBC / Round Cells', 'million/mL', 'Laboratory-specific', 'number'],
        ]);
        if (str_contains($key, 'STOOL FOR OCULT')) return self::template('Stool Occult Blood', [['method', 'Method', '', null, 'text'], ['result', 'Result', '', 'Negative / positive', 'text'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'URETRA SWAB')) return self::template('Urethral Swab', [['microscopy', 'Microscopy', '', null, 'textarea'], ['organism', 'Organism Identified', '', null, 'textarea'], ['culture', 'Culture', '', 'No growth / organism identified', 'textarea'], ['sensitivity', 'Sensitivity', '', 'Method and laboratory report', 'textarea']]);
        if (str_contains($key, 'URINE ANALYSIS')) return self::template('Urinalysis', [
            ['colour', 'Colour', '', null, 'text'], ['appearance', 'Appearance', '', null, 'text'], ['specific_gravity', 'Specific Gravity', '', 'Laboratory-specific', 'number'], ['ph', 'pH', '', 'Laboratory-specific', 'number'],
            ['protein', 'Protein', '', 'Negative / trace / laboratory interpretation', 'text'], ['glucose', 'Glucose', '', 'Negative / trace / laboratory interpretation', 'text'], ['ketones', 'Ketones', '', 'Negative / trace / laboratory interpretation', 'text'], ['blood', 'Blood', '', 'Negative / trace / laboratory interpretation', 'text'], ['nitrite', 'Nitrite', '', 'Negative / positive', 'text'], ['leukocyte_esterase', 'Leukocyte Esterase', '', 'Negative / positive', 'text'], ['microscopy', 'Microscopy (RBC/WBC/Casts/Crystals)', '', null, 'textarea'],
        ]);
        if (str_contains($key, 'BENZ-JONES')) return self::template('Urine Bence Jones Protein', [['method', 'Method', '', null, 'text'], ['result', 'Result', '', 'Not detected / detected or laboratory interpretation', 'text'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'V.DRL') || str_contains($key, 'SYPHILIS')) return self::template('VDRL / Syphilis Screening', [['result', 'Result', '', 'Non-reactive / reactive', 'text'], ['titer', 'Titer', '', 'Report according to assay protocol', 'text'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'AAFB') || str_contains($key, 'AABX') || str_contains($key, 'AAFSX')) return self::template('Acid-Fast Bacilli Smear', [['specimen', 'Specimen', '', null, 'text'], ['smear_result', 'Smear Result / Grade', '', 'Negative or grading according to microscopy protocol', 'text'], ['comment', 'Comment', '', null, 'textarea']]);
        if (str_contains($key, 'HALF ROUTINE') || str_contains($key, 'HALF BODY')) return self::halfBodyTemplate();
        if (str_contains($key, 'FULL ROUTINE')) return self::fullRoutineTemplate();
        return null;
    }

    private static function halfBodyTemplate(): array
    {
        $fields = [
            ['patient_name', 'Patient Name', '', null, 'text'],
            ['patient_age_sex', 'Age / Sex', '', null, 'text'],
            ['test_date', 'Date', '', null, 'date'],
        ];
        $addNumeric = static function (string $key, string $label, string $unit, string $reference, string $flags, array $options = []) use (&$fields): void {
            $fields[] = [$key, $label, $unit, $reference, 'text'];
            $fields[] = [$key . '_status', $label . ' - Status', '', $flags, 'select', ['' => 'Select status'] + $options];
        };

        $addNumeric('blood_pressure', 'Patient & Vital Signs - Blood Pressure (BP)', 'mmHg', '< 120 / 80 mmHg', 'Normal / High', ['Normal' => 'Normal', 'High' => 'High']);
        $addNumeric('heart_rate', 'Patient & Vital Signs - Heart Rate (Pulse)', 'bpm', '60 - 100 bpm', 'Normal / Abnormal', ['Normal' => 'Normal', 'Abnormal' => 'Abnormal']);
        $addNumeric('bmi', 'Patient & Vital Signs - Body Mass Index (BMI)', 'kg/m2', '18.5 - 24.9 kg/m2', 'Normal / Abnormal', ['Normal' => 'Normal', 'Abnormal' => 'Abnormal']);

        $addNumeric('fbc_haemoglobin', '1. Full Blood Count - Hemoglobin (Hb)', 'g/dL', 'Male: 13.5 - 17.5; Female: 12.0 - 15.5', 'L / N / H', ['L' => 'Low', 'N' => 'Normal', 'H' => 'High']);
        $addNumeric('fbc_pcv', '1. Full Blood Count - Packed Cell Volume (PCV)', '%', 'Male: 40 - 52%; Female: 36 - 48%', 'L / N / H', ['L' => 'Low', 'N' => 'Normal', 'H' => 'High']);
        $addNumeric('fbc_wbc', '1. Full Blood Count - White Blood Cells (WBC)', 'x 10^9/L', '4.0 - 11.0 x 10^9/L', 'L / N / H', ['L' => 'Low', 'N' => 'Normal', 'H' => 'High']);
        $addNumeric('fbc_platelets', '1. Full Blood Count - Platelets', 'x 10^9/L', '150 - 450 x 10^9/L', 'L / N / H', ['L' => 'Low', 'N' => 'Normal', 'H' => 'High']);

        $addNumeric('fasting_blood_glucose', '2. Metabolic & Cholesterol - Fasting Blood Glucose', 'mmol/L', '3.9 - 5.5 mmol/L (70 - 99 mg/dL)', 'L / N / H', ['L' => 'Low', 'N' => 'Normal', 'H' => 'High']);
        $addNumeric('total_cholesterol', '2. Metabolic & Cholesterol - Total Cholesterol', 'mmol/L', '< 5.2 mmol/L (< 200 mg/dL)', 'N / H', ['N' => 'Normal', 'H' => 'High']);
        $addNumeric('triglycerides', '2. Metabolic & Cholesterol - Triglycerides', 'mmol/L', '< 1.7 mmol/L (< 150 mg/dL)', 'N / H', ['N' => 'Normal', 'H' => 'High']);

        $addNumeric('creatinine', '3. Basic Organ & Urine - Creatinine (Kidney)', 'umol/L', '60 - 110 umol/L (0.7 - 1.2 mg/dL)', 'L / N / H', ['L' => 'Low', 'N' => 'Normal', 'H' => 'High']);
        $addNumeric('alt_sgpt', '3. Basic Organ & Urine - ALT / SGPT (Liver)', 'U/L', '7 - 56 U/L', 'N / H', ['N' => 'Normal', 'H' => 'High']);
        $addNumeric('urine_protein_glucose', '3. Basic Organ & Urine - Urine Protein / Glucose', '', 'Negative / Nil', 'Normal / Abnormal', ['Normal' => 'Normal', 'Abnormal' => 'Abnormal']);
        $addNumeric('urine_pus_cells', '3. Basic Organ & Urine - Urine Pus Cells', '/ hpf', '0 - 2 / hpf', 'Normal / Abnormal', ['Normal' => 'Normal', 'Abnormal' => 'Abnormal']);

        $fields[] = ['half_body_comments', 'Additional Half Body Test Comments', '', null, 'textarea'];
        self::appendBloodGroupAndScreening($fields, 'half');
        self::appendUrinalysis($fields, 'half');
        self::appendPcv($fields, 'half');
        return self::template('Half Body Test / Patient and Basic Screening Panel', $fields);
    }

    private static function fullRoutineTemplate(): array
    {
        $fields = [
            ['component', 'Current Routine Panel - Test Component', '', null, 'text'],
            ['result_value', 'Current Routine Panel - Result', '', null, 'text'],
            ['unit', 'Current Routine Panel - Unit', '', null, 'text'],
            ['reference_range', 'Current Routine Panel - Reference Range', '', 'Enter the laboratory/analyzer-specific interval', 'text'],
            ['comment', 'Current Routine Panel - Comment', '', null, 'textarea'],
        ];
        self::appendFbc($fields, 'full_routine');
        self::appendBloodGroupAndScreening($fields, 'full_routine');
        self::appendUrinalysis($fields, 'full_routine');
        self::appendPcv($fields, 'full_routine');
        self::appendElectrolytesUreaCreatinine($fields, 'full_routine');
        self::appendLiverFunction($fields, 'full_routine');
        return self::template('Full Routine Laboratory Panel', $fields);
    }

    private static function appendFbc(array &$fields, string $prefix): void
    {
        $fields[] = [$prefix . '_fbc_haemoglobin', 'Full Blood Count - Hemoglobin (Hb)', 'g/dL', 'Male: 13.5 - 17.5; Female: 12.0 - 15.5', 'number'];
        $fields[] = [$prefix . '_fbc_pcv', 'Full Blood Count - Packed Cell Volume (PCV)', '%', 'Male: 40 - 52%; Female: 36 - 48%', 'number'];
        $fields[] = [$prefix . '_fbc_wbc', 'Full Blood Count - White Blood Cells (WBC)', 'x 10^9/L', '4.0 - 11.0 x 10^9/L', 'number'];
        $fields[] = [$prefix . '_fbc_platelets', 'Full Blood Count - Platelets', 'x 10^9/L', '150 - 450 x 10^9/L', 'number'];
    }

    private static function appendBloodGroupAndScreening(array &$fields, string $prefix): void
    {
        $fields[] = [$prefix . '_blood_group', 'Blood Group / ABO-Rh', '', 'Record ABO and Rh group', 'text'];
        foreach ([
            ['rvs', 'RVS / HIV I & II', 'Non-Reactive'],
            ['hcv', 'HCV / Anti-HCV', 'Non-Reactive'],
            ['hbsag', 'HBsAg (Hepatitis B)', 'Non-Reactive'],
        ] as [$key, $label, $reference]) {
            $fields[] = [$prefix . '_' . $key, $label, '', $reference, 'select', [
                '' => 'Select result', 'Reactive' => 'Reactive', 'Non-Reactive' => 'Non-Reactive',
            ]];
        }
    }

    private static function appendUrinalysis(array &$fields, string $prefix): void
    {
        $fields[] = [$prefix . '_urine_colour', 'Urinalysis - Colour', '', 'Laboratory observation', 'text'];
        $fields[] = [$prefix . '_urine_appearance', 'Urinalysis - Appearance', '', 'Clear / hazy / turbid as observed', 'text'];
        $fields[] = [$prefix . '_urine_specific_gravity', 'Urinalysis - Specific Gravity', '', 'Laboratory/analyzer-specific', 'text'];
        $fields[] = [$prefix . '_urine_ph', 'Urinalysis - pH', '', 'Laboratory/analyzer-specific', 'text'];
        $fields[] = [$prefix . '_urine_protein', 'Urinalysis - Protein', '', 'Negative / trace / positive', 'text'];
        $fields[] = [$prefix . '_urine_glucose', 'Urinalysis - Glucose', '', 'Negative / trace / positive', 'text'];
        $fields[] = [$prefix . '_urine_ketones', 'Urinalysis - Ketones', '', 'Negative / trace / positive', 'text'];
        $fields[] = [$prefix . '_urine_blood', 'Urinalysis - Blood', '', 'Negative / trace / positive', 'text'];
        $fields[] = [$prefix . '_urine_nitrite', 'Urinalysis - Nitrite', '', 'Negative / positive', 'text'];
        $fields[] = [$prefix . '_urine_leukocyte_esterase', 'Urinalysis - Leukocyte Esterase', '', 'Negative / positive', 'text'];
        $fields[] = [$prefix . '_urine_microscopy', 'Urinalysis - Microscopy (RBC/WBC/Casts/Crystals)', '', null, 'textarea'];
    }

    private static function appendPcv(array &$fields, string $prefix): void
    {
        $fields[] = [$prefix . '_pcv_hct', 'Packed Cell Volume (PCV / HCT)', '%', 'Male: 40 - 52%; Female: 36 - 48%', 'number'];
    }

    private static function appendElectrolytesUreaCreatinine(array &$fields, string $prefix): void
    {
        $fields[] = [$prefix . '_e_u_cr_urea', 'E/U/Cr - Urea', 'mmol/L', '2.5 - 7.1 mmol/L (15 - 42 mg/dL)', 'number'];
        $fields[] = [$prefix . '_e_u_cr_creatinine', 'E/U/Cr - Creatinine', 'umol/L', '60 - 110 umol/L (0.7 - 1.2 mg/dL)', 'number'];
        $fields[] = [$prefix . '_e_u_cr_sodium', 'E/U/Cr - Sodium (Na+)', 'mmol/L', '135 - 145 mmol/L', 'number'];
        $fields[] = [$prefix . '_e_u_cr_potassium', 'E/U/Cr - Potassium (K+)', 'mmol/L', '3.5 - 5.0 mmol/L', 'number'];
        $fields[] = [$prefix . '_e_u_cr_chloride', 'E/U/Cr - Chloride (Cl-)', 'mmol/L', '98 - 106 mmol/L', 'number'];
        $fields[] = [$prefix . '_e_u_cr_bicarbonate', 'E/U/Cr - Bicarbonate (HCO3-)', 'mmol/L', '22 - 29 mmol/L', 'number'];
    }

    private static function appendLiverFunction(array &$fields, string $prefix): void
    {
        $fields[] = [$prefix . '_lft_alt', 'LFT - ALT (SGPT)', 'U/L', '7 - 56 U/L', 'number'];
        $fields[] = [$prefix . '_lft_ast', 'LFT - AST (SGOT)', 'U/L', '10 - 40 U/L', 'number'];
        $fields[] = [$prefix . '_lft_alp', 'LFT - Alkaline Phosphatase (ALP)', 'U/L', '44 - 147 U/L; use local age-specific range', 'number'];
        $fields[] = [$prefix . '_lft_total_bilirubin', 'LFT - Total Bilirubin', 'umol/L', '3 - 17 umol/L (0.2 - 1.0 mg/dL)', 'number'];
        $fields[] = [$prefix . '_lft_direct_bilirubin', 'LFT - Direct Bilirubin', 'umol/L', '0 - 5 umol/L; use local laboratory range', 'number'];
        $fields[] = [$prefix . '_lft_albumin', 'LFT - Albumin', 'g/L', '35 - 50 g/L (3.5 - 5.0 g/dL)', 'number'];
    }

    private static function fullBodyTemplate(): array
    {
        $fields = [];
        $addNumeric = static function (string $key, string $label, string $unit, string $reference, string $flags = 'L / N / H') use (&$fields): void {
            $fields[] = [$key, $label, $unit, $reference, 'number'];
            $fields[] = [$key . '_flag', $label . ' - Flag', '', $flags, 'select', ['' => 'Select flag', 'L' => 'Low', 'N' => 'Normal', 'H' => 'High']];
        };
        $addText = static function (string $key, string $label, string $reference, array $options = []) use (&$fields): void {
            $fields[] = [$key, $label, '', $reference, $options === [] ? 'text' : 'select', $options];
        };

        $addNumeric('fbc_haemoglobin', '1. Full Blood Count - Hemoglobin (Hb)', 'g/dL', 'Male: 13.5 - 17.5; Female: 12.0 - 15.5');
        $addNumeric('fbc_pcv', '1. Full Blood Count - Packed Cell Volume (PCV)', '%', 'Male: 40 - 52%; Female: 36 - 48%');
        $addNumeric('fbc_wbc', '1. Full Blood Count - White Blood Cells (WBC)', 'x 10^9/L', '4.0 - 11.0 x 10^9/L');
        $addNumeric('fbc_platelets', '1. Full Blood Count - Platelets', 'x 10^9/L', '150 - 450 x 10^9/L');

        $addNumeric('blood_sugar_fasting', '2. Blood Sugar - Fasting Blood Glucose', 'mmol/L', '3.9 - 5.5 mmol/L (70 - 99 mg/dL)');
        $addNumeric('blood_sugar_hba1c', '2. Blood Sugar - HbA1c (3-Month Average)', '%', '< 5.7%; Prediabetes: 5.7 - 6.4%', 'N / H');

        $addNumeric('lipid_total_cholesterol', '3. Lipid Profile - Total Cholesterol', 'mmol/L', '< 5.2 mmol/L (< 200 mg/dL)', 'N / H');
        $addNumeric('lipid_ldl', '3. Lipid Profile - LDL (Bad Cholesterol)', 'mmol/L', '< 2.6 mmol/L (< 100 mg/dL)', 'N / H');
        $addNumeric('lipid_hdl', '3. Lipid Profile - HDL (Good Cholesterol)', 'mmol/L', 'Male: > 1.0 mmol/L (> 40 mg/dL); Female: > 1.3 mmol/L (> 50 mg/dL)', 'L / N');
        $addNumeric('lipid_triglycerides', '3. Lipid Profile - Triglycerides', 'mmol/L', '< 1.7 mmol/L (< 150 mg/dL)', 'N / H');

        $addNumeric('kidney_creatinine', '4. Kidney Function - Creatinine', 'umol/L', '60 - 110 umol/L (0.7 - 1.2 mg/dL)');
        $addNumeric('kidney_urea', '4. Kidney Function - Urea', 'mmol/L', '2.5 - 7.1 mmol/L (15 - 42 mg/dL)');
        $addNumeric('kidney_sodium', '4. Kidney Function - Sodium (Na+)', 'mmol/L', '135 - 145 mmol/L');
        $addNumeric('kidney_potassium', '4. Kidney Function - Potassium (K+)', 'mmol/L', '3.5 - 5.0 mmol/L');

        $addNumeric('lft_alt', '5. Liver Function - ALT (SGPT)', 'U/L', '7 - 56 U/L', 'N / H');
        $addNumeric('lft_ast', '5. Liver Function - AST (SGOT)', 'U/L', '10 - 40 U/L', 'N / H');
        $addNumeric('lft_total_bilirubin', '5. Liver Function - Total Bilirubin', 'umol/L', '3 - 17 umol/L (0.2 - 1.0 mg/dL)', 'N / H');
        $addNumeric('lft_albumin', '5. Liver Function - Albumin', 'g/L', '35 - 50 g/L (3.5 - 5.0 g/dL)');

        $addNumeric('tft_tsh', '6. Thyroid Function - TSH', 'mIU/L', '0.4 - 4.0 mIU/L');
        $addNumeric('tft_ft4', '6. Thyroid Function - Free T4 (FT4)', 'pmol/L', '12 - 22 pmol/L (0.9 - 1.7 ng/dL)');
        $addNumeric('tft_ft3', '6. Thyroid Function - Free T3 (FT3)', 'pmol/L', '3.1 - 6.8 pmol/L (2.0 - 4.4 pg/mL)');

        $addText('diagnostic_urine_protein_glucose', '7. Urinalysis - Urine Protein / Glucose', 'Negative / Nil');
        $addText('diagnostic_urine_cells', '7. Urinalysis - Urine Pus Cells / RBCs', '0 - 2 / hpf (Negative)');
        $addText('diagnostic_hbsag', '7. Infectious Screening - HBsAg (Hepatitis B)', 'Non-Reactive', ['' => 'Select result', 'Reactive' => 'Reactive', 'Non-Reactive' => 'Non-Reactive']);
        $addText('diagnostic_hcv', '7. Infectious Screening - Anti-HCV (Hepatitis C)', 'Non-Reactive', ['' => 'Select result', 'Reactive' => 'Reactive', 'Non-Reactive' => 'Non-Reactive']);
        $addText('diagnostic_hiv', '7. Infectious Screening - HIV I & II', 'Non-Reactive', ['' => 'Select result', 'Reactive' => 'Reactive', 'Non-Reactive' => 'Non-Reactive']);
        $addText('diagnostic_ecg', '7. Diagnostic Summary - Electrocardiogram (ECG)', 'Normal sinus rhythm');
        $addText('diagnostic_chest_xray', '7. Diagnostic Summary - Chest X-Ray', 'Clear lung fields, normal heart size');

        $addNumeric('preventive_psa', '8. Preventive Screening - PSA (Prostate)', 'ng/mL', '< 4.0 ng/mL', 'N / H');
        $addText('preventive_pap_hpv', '8. Preventive Screening - Pap Smear / HPV', 'Normal / Abnormal', ['' => 'Select result', 'Normal' => 'Normal', 'Abnormal' => 'Abnormal']);
        $addText('preventive_mammogram', '8. Preventive Screening - Mammogram', 'BI-RADS category');
        $addText('preventive_stool', '8. Preventive Screening - Stool FIT / Colonoscopy', 'Negative / Positive / Normal', ['' => 'Select result', 'Negative' => 'Negative', 'Positive' => 'Positive', 'Normal' => 'Normal']);
        $addNumeric('preventive_dexa', '8. Preventive Screening - DEXA Bone Scan T-Score', '', '> -1.0', 'N / H');

        $fields[] = ['full_body_comments', 'Additional Full Body Test Comments', '', null, 'textarea'];
        self::appendBloodGroupAndScreening($fields, 'full_test');
        self::appendUrinalysis($fields, 'full_test');
        self::appendPcv($fields, 'full_test');
        self::appendElectrolytesUreaCreatinine($fields, 'full_test');
        self::appendLiverFunction($fields, 'full_test');
        return self::template('Full Body Test / Comprehensive Screening Panel', $fields);
    }

    private static function template(string $title, array $fields): array
    {
        return ['title' => $title, 'fields' => array_map(static fn(array $field): array => [
            'key' => $field[0], 'label' => $field[1], 'unit' => $field[2], 'reference' => $field[3], 'type' => $field[4], 'options' => $field[5] ?? [],
        ], $fields)];
    }
}
