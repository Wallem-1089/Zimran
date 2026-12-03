-- Updated Pharmacy & Medical Supplies selling price list.
-- Existing Pharmacy rows are updated by normalized name; missing rows are added.
-- Pack-priced entries retain Pack as their catalogue unit.

CREATE TEMPORARY TABLE tmp_pharmacy_updated_prices (
    seq INT NOT NULL PRIMARY KEY,
    item_name VARCHAR(255) NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    item_unit VARCHAR(40) NOT NULL
);

INSERT INTO tmp_pharmacy_updated_prices (seq, item_name, unit_price, item_unit) VALUES
(1,'Inj Bone Max (Small)',350000,'Unit'),
(2,'Inj Bone Max (Big)',600000,'Unit'),
(3,'Inj Resyno - one',150000,'Unit'),
(4,'Inj Vitamin B12',2500,'Amp'),
(5,'Inj Tinidazole',5000,'Unit'),
(6,'Inj Actinal',10000,'Unit'),
(7,'Inj Clindamycin 600mg',10000,'Unit'),
(8,'Inj Meropenem 500mg',10000,'Unit'),
(9,'Inj Voatherm',10000,'Unit'),
(10,'Inj Zinamether',7000,'Unit'),
(11,'Inj Cefotaxime 1g',12000,'Unit'),
(12,'Inj Hydroxocobalamin',18000,'Vial'),
(13,'Tab Vasoprim 75mg',200,'Tablet'),
(14,'Syr Multivite',5000,'Bottle'),
(15,'Cap Chloramphenicol (divide) 150g',700,'Capsule'),
(16,'Tab Ibuprofen Dispersible',500,'Tablet'),
(17,'Tab Renerve plus',900,'Tablet'),
(18,'Drez powder',25000,'Unit'),
(19,'Nucleo forte C.M.P.',1100,'Capsule'),
(20,'Tab Donepezil',500,'Tablet'),
(21,'Tab Etoricoxib 90mg',800,'Tablet'),
(22,'Tab Etoricoxib 60mg',500,'Tablet'),
(23,'Cap Memoril forte',1000,'Capsule'),
(24,'Tab Bone Pride',1000,'Tablet'),
(25,'Tab Vacutro 50mg',2000,'Tablet'),
(26,'Tab Nidof',800,'Tablet'),
(27,'Cap Slow - K',1000,'Capsule'),
(28,'Tab Citicoline',800,'Tablet'),
(29,'Tab Cognitol',300,'Tablet'),
(30,'Colonax',20000,'Unit'),
(31,'Calvit D3 Max',800,'Tablet'),
(32,'Tab Effervescent Multivite',10000,'Unit'),
(33,'Tab Ranitidine 150mg',300,'Tablet'),
(34,'Tab Bonveo',800,'Tablet'),
(35,'Knee Immobilizer',80000,'Unit'),
(36,'Tab Amaryl 2mg',800,'Tablet'),
(37,'Tab Amaryl 4mg',1000,'Tablet'),
(38,'Supp Anudol',1300,'Suppository'),
(39,'Silicon Catheter (All sizes)',5000,'Unit'),
(40,'Hematuria Catheter',7000,'Unit'),
(41,'Tab Tizanidine 2mg',500,'Tablet'),
(42,'Tab Atenolol 100mg',800,'Tablet'),
(43,'Tab Atenolol 50mg',500,'Tablet'),
(44,'Tab Pregnacare',34000,'Pack'),
(45,'Tab Rabeprazole /Domperidone',800,'Tablet'),
(46,'Tab Carvedilol 25mg',800,'Tablet'),
(47,'Tab Calvit-D',500,'Tablet'),
(48,'Tab Centrum',800,'Tablet'),
(49,'Tab Olamzepin 10mg',700,'Tablet'),
(50,'Tab Olamzepin 5mg',500,'Tablet'),
(51,'Tab Fansidar',500,'Tablet'),
(52,'Tab Spironolactone 25mg',800,'Tablet'),
(53,'Cap Antalgex-T',1000,'Capsule'),
(54,"Sol. Tot'hema",1000,'Solution'),
(55,'Tab Telmisartan/Hydrochlorothiazide',800,'Tablet'),
(56,'Tab Atenolol 30mg',800,'Tablet'),
(57,'Tab Labetolol 100mg',800,'Tablet'),
(58,'Caustic Rev',20000,'Unit'),
(59,'Tab Valsartan 80mg',500,'Tablet'),
(60,'Gran Floranorm',1500,'Unit'),
(61,'Tab D-Artepp 80/640mg',8000,'Pack'),
(62,'Tab Levofloxacin 750mg',700,'Tablet'),
(63,'Tab Levofloxacin 500mg',700,'Tablet'),
(64,'Tab Marcfix 325mg',700,'Tablet'),
(65,'Tab Ginko Baloba',500,'Unit'),
(66,'A&V Cutaneous Stick',30000,'Unit'),
(67,'Infusion Paracetamol 1g',5500,'Unit'),
(68,'Inj Tavanic',90000,'Unit'),
(69,'Inj Tinimax',3000,'Unit'),
(70,'Inj Tramadol',3000,'Unit'),
(71,'Inj Chloroquine',2500,'Unit'),
(72,'Inj Potassioun Chloride',3500,'Unit'),
(73,'Inj Arteether',10000,'Pack'),
(74,'Inj ceftriaxone 1g',5000,'Unit'),
(75,'Inj Diclofenac',3000,'Unit'),
(76,'Inj Depo (Triamcinolone) 40mg',15000,'Unit'),
(77,'Inj Meropenem 1g',25000,'Unit'),
(78,'Inj Ceftazidine',20000,'Unit'),
(79,'Inj Diazepam',5600,'Unit'),
(80,'Inj Flagyl',3500,'Unit'),
(81,'Inj Metoclpramide',2500,'Unit'),
(82,'Inj Omeprazole',3500,'Unit');

UPDATE billable_items bi
INNER JOIN tmp_pharmacy_updated_prices t
    ON UPPER(TRIM(REPLACE(REPLACE(bi.item_name, '  ', ' '), '  ', ' '))) = UPPER(TRIM(t.item_name))
INNER JOIN departments d ON d.id = bi.department_id AND d.department_name = 'Pharmacy'
SET bi.unit_price = t.unit_price,
    bi.unit = t.item_unit,
    bi.item_type = 'Drug',
    bi.is_active = 1,
    bi.description = 'Updated Pharmacy selling price list item.',
    bi.updated_at = NOW();

INSERT INTO billable_items (
    item_code, item_name, item_type, department_id, description,
    unit_price, unit, is_active, created_by, created_at, updated_at
)
SELECT CONCAT('PHA-UPDATED-', LPAD(t.seq, 3, '0')),
       t.item_name,
       'Drug',
       d.id,
       'Updated Pharmacy selling price list item.',
       t.unit_price,
       t.item_unit,
       1,
       u.id,
       NOW(),
       NOW()
FROM tmp_pharmacy_updated_prices t
INNER JOIN departments d ON d.department_name = 'Pharmacy' AND d.is_active = 1
INNER JOIN users u ON u.id = (
    SELECT u2.id FROM users u2
    ORDER BY CASE WHEN u2.username = 'walter' THEN 0 ELSE 1 END, u2.id
    LIMIT 1
)
WHERE NOT EXISTS (
    SELECT 1
    FROM billable_items existing
    INNER JOIN departments existing_d ON existing_d.id = existing.department_id
        AND existing_d.department_name = 'Pharmacy'
    WHERE UPPER(TRIM(REPLACE(REPLACE(existing.item_name, '  ', ' '), '  ', ' '))) = UPPER(TRIM(t.item_name))
);

DROP TEMPORARY TABLE tmp_pharmacy_updated_prices;
