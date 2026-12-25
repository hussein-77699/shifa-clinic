-- ============================================================
-- «شفاء» — نظام إدارة عيادة طبية
-- Shifa Clinic Management System — database.sql
-- الاستيراد: phpMyAdmin > Import، أو من سطر الأوامر:
--   mysql -u root -p < database.sql
-- يعمل على MySQL 5.7+ / MariaDB 10.2+ (المرفقة مع XAMPP)
-- ============================================================

CREATE DATABASE IF NOT EXISTS shifa_clinic
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE shifa_clinic;

-- ضمان قراءة النصوص العربية UTF-8 مهما كانت إعدادات أداة الاستيراد
SET NAMES utf8mb4;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS patient_attachments;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS invoice_items;
DROP TABLE IF EXISTS invoices;
DROP TABLE IF EXISTS prescription_items;
DROP TABLE IF EXISTS prescriptions;
DROP TABLE IF EXISTS medical_records;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS medicines;
DROP TABLE IF EXISTS patients;
DROP TABLE IF EXISTS doctor_schedules;
DROP TABLE IF EXISTS doctors;
DROP TABLE IF EXISTS specialties;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- المستخدمون: كل من يسجل الدخول (مدير/استقبال/طبيب/مريض)
-- كلمات المرور مخزنة مشفرة بـ password_hash (bcrypt) فقط
-- ------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name     VARCHAR(100) NOT NULL,
  role          ENUM('admin','reception','doctor','patient') NOT NULL,
  email         VARCHAR(120) NULL,
  phone         VARCHAR(30)  NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE specialties (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(100) NOT NULL UNIQUE,
  description VARCHAR(255) NULL
) ENGINE=InnoDB;

-- الطبيب مرتبط بمستخدم (حساب دخول) وتخصص
CREATE TABLE doctors (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id          INT UNSIGNED NOT NULL UNIQUE,
  specialty_id     INT UNSIGNED NOT NULL,
  consultation_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
  room_number      VARCHAR(20) NULL,
  bio              VARCHAR(255) NULL,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_doctors_user      FOREIGN KEY (user_id)      REFERENCES users(id)       ON DELETE CASCADE,
  CONSTRAINT fk_doctors_specialty FOREIGN KEY (specialty_id) REFERENCES specialties(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- أيام وساعات عمل الطبيب (day_of_week: 0=الأحد ... 6=السبت)
CREATE TABLE doctor_schedules (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  doctor_id   INT UNSIGNED NOT NULL,
  day_of_week TINYINT UNSIGNED NOT NULL,
  start_time  TIME NOT NULL,
  end_time    TIME NOT NULL,
  UNIQUE KEY uq_doctor_day (doctor_id, day_of_week),
  CONSTRAINT fk_schedule_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- المريض قد يكون له حساب دخول (user_id) أو لا
CREATE TABLE patients (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id          INT UNSIGNED NULL UNIQUE,
  full_name        VARCHAR(100) NOT NULL,
  gender           ENUM('male','female') NOT NULL DEFAULT 'male',
  birth_date       DATE NULL,
  phone            VARCHAR(30) NOT NULL,
  email            VARCHAR(120) NULL,
  address          VARCHAR(255) NULL,
  blood_type       VARCHAR(5) NULL,
  allergies        VARCHAR(255) NULL,
  chronic_diseases VARCHAR(255) NULL,
  photo_path       VARCHAR(255) NULL,
  created_by       INT UNSIGNED NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_patients_user    FOREIGN KEY (user_id)    REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_patients_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE medicines (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(120) NOT NULL UNIQUE,
  generic_name VARCHAR(120) NULL,
  form         VARCHAR(50) NULL,          -- أقراص/شراب/حقن...
  strength     VARCHAR(50) NULL,          -- 500mg مثلًا
  description  VARCHAR(255) NULL,
  is_active    TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- المواعيد
-- slot_key عمود مولّد: يمنع حجز الطبيب نفسه في التاريخ والوقت نفسه
-- ما دام الموعد فعّالًا، ويسمح بإعادة الحجز بعد الإلغاء (NULL لا يتعارض)
CREATE TABLE appointments (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id       INT UNSIGNED NOT NULL,
  doctor_id        INT UNSIGNED NOT NULL,
  appointment_date DATE NOT NULL,
  appointment_time TIME NOT NULL,
  reason           VARCHAR(255) NULL,
  status           ENUM('scheduled','waiting','in_exam','completed','cancelled','no_show')
                   NOT NULL DEFAULT 'scheduled',
  created_by       INT UNSIGNED NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  slot_key VARCHAR(60) GENERATED ALWAYS AS (
    CASE WHEN status IN ('scheduled','waiting','in_exam','completed')
         THEN CONCAT(doctor_id,'-',appointment_date,'-',appointment_time)
         ELSE NULL END
  ) STORED,
  UNIQUE KEY uq_doctor_slot (slot_key),
  KEY idx_appt_date (appointment_date),
  KEY idx_appt_doctor (doctor_id),
  CONSTRAINT fk_appt_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_appt_doctor  FOREIGN KEY (doctor_id)  REFERENCES doctors(id)  ON DELETE RESTRICT,
  CONSTRAINT fk_appt_creator FOREIGN KEY (created_by) REFERENCES users(id)    ON DELETE SET NULL
) ENGINE=InnoDB;

-- السجل الطبي للزيارة (واحد لكل موعد)
CREATE TABLE medical_records (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  appointment_id INT UNSIGNED NOT NULL UNIQUE,
  patient_id     INT UNSIGNED NOT NULL,
  doctor_id      INT UNSIGNED NOT NULL,
  symptoms       TEXT NULL,
  diagnosis      TEXT NOT NULL,
  notes          TEXT NULL,
  visit_date     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_record_appt    FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
  CONSTRAINT fk_record_patient FOREIGN KEY (patient_id)     REFERENCES patients(id)     ON DELETE CASCADE,
  CONSTRAINT fk_record_doctor  FOREIGN KEY (doctor_id)      REFERENCES doctors(id)      ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE prescriptions (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  medical_record_id INT UNSIGNED NOT NULL UNIQUE,
  patient_id        INT UNSIGNED NOT NULL,
  doctor_id         INT UNSIGNED NOT NULL,
  instructions      VARCHAR(255) NULL,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_presc_record  FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE,
  CONSTRAINT fk_presc_patient FOREIGN KEY (patient_id)        REFERENCES patients(id)        ON DELETE CASCADE,
  CONSTRAINT fk_presc_doctor  FOREIGN KEY (doctor_id)         REFERENCES doctors(id)         ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE prescription_items (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  prescription_id INT UNSIGNED NOT NULL,
  medicine_id     INT UNSIGNED NOT NULL,
  dosage          VARCHAR(100) NOT NULL,   -- مثال: قرص واحد
  frequency       VARCHAR(100) NOT NULL,   -- مثال: 3 مرات يوميًا
  duration        VARCHAR(100) NOT NULL,   -- مثال: 5 أيام
  notes           VARCHAR(255) NULL,
  CONSTRAINT fk_pitem_presc    FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE,
  CONSTRAINT fk_pitem_medicine FOREIGN KEY (medicine_id)     REFERENCES medicines(id)     ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE invoices (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  appointment_id INT UNSIGNED NULL UNIQUE,
  patient_id     INT UNSIGNED NOT NULL,
  doctor_id      INT UNSIGNED NULL,
  subtotal       DECIMAL(10,2) NOT NULL DEFAULT 0,
  discount       DECIMAL(10,2) NOT NULL DEFAULT 0,
  total          DECIMAL(10,2) NOT NULL DEFAULT 0,
  status         ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  notes          VARCHAR(255) NULL,
  issued_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_invoice_appt    FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE SET NULL,
  CONSTRAINT fk_invoice_patient FOREIGN KEY (patient_id)     REFERENCES patients(id)     ON DELETE CASCADE,
  CONSTRAINT fk_invoice_doctor  FOREIGN KEY (doctor_id)      REFERENCES doctors(id)      ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE invoice_items (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id  INT UNSIGNED NOT NULL,
  description VARCHAR(150) NOT NULL,
  quantity    INT UNSIGNED NOT NULL DEFAULT 1,
  unit_price  DECIMAL(10,2) NOT NULL DEFAULT 0,
  line_total  DECIMAL(10,2) NOT NULL DEFAULT 0,
  CONSTRAINT fk_iitem_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE payments (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id  INT UNSIGNED NOT NULL,
  amount      DECIMAL(10,2) NOT NULL,
  method      ENUM('cash','card','transfer') NOT NULL DEFAULT 'cash',
  notes       VARCHAR(255) NULL,
  received_by INT UNSIGNED NULL,
  paid_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_payment_invoice  FOREIGN KEY (invoice_id)  REFERENCES invoices(id) ON DELETE CASCADE,
  CONSTRAINT fk_payment_receiver FOREIGN KEY (received_by) REFERENCES users(id)    ON DELETE SET NULL
) ENGINE=InnoDB;

-- مرفقات المريض (نتائج تحاليل/أشعة) — الملف على القرص والبيانات هنا
CREATE TABLE patient_attachments (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id    INT UNSIGNED NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name   VARCHAR(255) NOT NULL,
  mime_type     VARCHAR(100) NOT NULL,
  file_size     INT UNSIGNED NOT NULL,
  uploaded_by   INT UNSIGNED NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_attach_patient  FOREIGN KEY (patient_id)  REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_attach_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id)    ON DELETE SET NULL
) ENGINE=InnoDB;

-- سجل تدقيق: من فعل ماذا ومتى
CREATE TABLE audit_logs (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NULL,
  action     VARCHAR(60) NOT NULL,
  entity     VARCHAR(60) NOT NULL,
  entity_id  INT UNSIGNED NULL,
  details    VARCHAR(255) NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- بيانات تجريبية
-- الحسابات: admin/admin123 — reception/reception123
--            doctor/doctor123 — patient/patient123
-- ============================================================
INSERT INTO users (id, username, password_hash, full_name, role, email, phone) VALUES
(1,'admin',     '$2y$10$a9cZ9TVABxyVXJSvK.jApeqI8DJ8fu0wC6S24zk7TTm.R3djYJh9y','مدير النظام','admin','admin@shifa.local','770000001'),
(2,'reception', '$2y$10$ent1TnjNQyLZo9l/QVEno.9q0Q.zCs4.pPhhtJOGu4kM3YKkic12S','سارة الاستقبال','reception','reception@shifa.local','770000002'),
(3,'doctor',    '$2y$10$cGI1K/kRCBB5WnDkIDW/HuVufSQcyba6H8FDIBH75hJ7LByFqE4me','د. أحمد الشريف','doctor','ahmed@shifa.local','770000003'),
(4,'dr.mona',   '$2y$10$cGI1K/kRCBB5WnDkIDW/HuVufSQcyba6H8FDIBH75hJ7LByFqE4me','د. منى الحداد','doctor','mona@shifa.local','770000004'),
(5,'dr.khaled', '$2y$10$cGI1K/kRCBB5WnDkIDW/HuVufSQcyba6H8FDIBH75hJ7LByFqE4me','د. خالد العمري','doctor','khaled@shifa.local','770000005'),
(6,'patient',   '$2y$10$Pw.rsGJIsLhH2C37LOoIyeuoTftXTbD09zsEaUJnA6w6lEQ7faUlW','محمد علي حسن','patient','mohamed@example.com','771111111');

INSERT INTO specialties (id, name, description) VALUES
(1,'طب عام','الكشف العام والتشخيص الأولي'),
(2,'أطفال','صحة الأطفال والرضع'),
(3,'أسنان','علاج وتجميل الأسنان'),
(4,'باطنية','أمراض الجهاز الهضمي والباطنية'),
(5,'جلدية','أمراض الجلد والشعر');

INSERT INTO doctors (id, user_id, specialty_id, consultation_fee, room_number, bio) VALUES
(1,3,1,3000,'101','طبيب عام — خبرة 10 سنوات'),
(2,4,2,4000,'102','استشارية طب أطفال'),
(3,5,4,5000,'103','أخصائي باطنية ومناظير');

-- جداول العمل: الأحد(0) إلى الخميس(4)
INSERT INTO doctor_schedules (doctor_id, day_of_week, start_time, end_time) VALUES
(1,0,'09:00','14:00'),(1,1,'09:00','14:00'),(1,2,'09:00','14:00'),(1,3,'09:00','14:00'),(1,4,'09:00','14:00'),
(2,0,'10:00','15:00'),(2,1,'10:00','15:00'),(2,2,'10:00','15:00'),(2,3,'10:00','15:00'),
(3,1,'16:00','20:00'),(3,3,'16:00','20:00'),(3,6,'16:00','20:00');

INSERT INTO patients (id, user_id, full_name, gender, birth_date, phone, email, address, blood_type, allergies, chronic_diseases, created_by) VALUES
(1,6,   'محمد علي حسن','male',  '1995-03-12','771111111','mohamed@example.com','صنعاء — شارع الستين','O+','البنسلين','لا يوجد',2),
(2,NULL,'فاطمة الزهراء أحمد','female','2001-07-25','772222222',NULL,'صنعاء — حدة','A+',NULL,'الربو',2),
(3,NULL,'عبدالله سالم ناصر','male','1988-11-02','773333333',NULL,'عدن — المعلا','B+',NULL,'السكري النوع الثاني',2),
(4,NULL,'نور الهدى خالد','female','2015-05-19','774444444',NULL,'تعز — الجحملية','AB+',NULL,NULL,2),
(5,NULL,'يوسف إبراهيم عمر','male','1979-01-30','775555555',NULL,'الحديدة — الكورنيش','O-',NULL,'ارتفاع ضغط الدم',2),
(6,NULL,'ريم سامي فاروق','female','1999-09-14','776666666',NULL,'إب — الظهار','A-',NULL,NULL,2);

INSERT INTO medicines (id, name, generic_name, form, strength, description) VALUES
(1,'بنادول','باراسيتامول','أقراص','500mg','مسكن وخافض حرارة'),
(2,'أموكسيسيلين','أموكسيسيلين','كبسولات','500mg','مضاد حيوي'),
(3,'أوجمنتين','أموكسيسيلين + كلافولانيك','أقراص','625mg','مضاد حيوي واسع الطيف'),
(4,'بروفين','إيبوبروفين','أقراص','400mg','مسكن ومضاد التهاب'),
(5,'أوميبرازول','أوميبرازول','كبسولات','20mg','للحموضة وقرحة المعدة'),
(6,'سيتريزين','سيتريزين','أقراص','10mg','مضاد حساسية'),
(7,'ميتفورمين','ميتفورمين','أقراص','850mg','للسكري النوع الثاني'),
(8,'أملوديبين','أملوديبين','أقراص','5mg','لضغط الدم'),
(9,'فيتامين د','كوليكالسيفيرول','كبسولات','50000 IU','مكمل غذائي'),
(10,'شراب سعال','ديكستروميثورفان','شراب','120ml','مهدئ للسعال');

-- مواعيد بتاريخ نسبي لليوم حتى تظهر قائمة اليوم عند الاستيراد في أي يوم
INSERT INTO appointments (id, patient_id, doctor_id, appointment_date, appointment_time, reason, status, created_by) VALUES
(1,3,1,CURDATE()-INTERVAL 6 DAY,'09:30','صداع مستمر','completed',2),
(2,5,3,CURDATE()-INTERVAL 5 DAY,'16:30','متابعة ضغط الدم','completed',2),
(3,2,1,CURDATE()-INTERVAL 3 DAY,'10:00','نزلة برد وحرارة','completed',2),
(4,4,2,CURDATE()-INTERVAL 2 DAY,'11:00','فحص دوري','completed',2),
(5,6,1,CURDATE()-INTERVAL 1 DAY,'09:00','ألم في الحلق','no_show',2),
(6,1,1,CURDATE(),'09:00','ألم أسفل الظهر','waiting',2),
(7,2,1,CURDATE(),'09:30','متابعة الربو','waiting',2),
(8,4,2,CURDATE(),'10:30','تطعيم وفحص نمو','scheduled',2),
(9,3,3,CURDATE(),'16:00','متابعة السكري','scheduled',2),
(10,6,2,CURDATE()+INTERVAL 1 DAY,'11:30','حساسية جلدية','scheduled',2),
(11,5,1,CURDATE()+INTERVAL 2 DAY,'10:00','فحص عام','scheduled',2),
(12,1,3,CURDATE()+INTERVAL 3 DAY,'17:00','ألم معدة','scheduled',2);

INSERT INTO medical_records (id, appointment_id, patient_id, doctor_id, symptoms, diagnosis, notes, visit_date) VALUES
(1,1,3,1,'صداع منذ أسبوع مع دوخة خفيفة','صداع توتري — ضغط الدم طبيعي','نصح بتقليل الكافيين وتنظيم النوم', NOW()-INTERVAL 6 DAY),
(2,2,5,3,'قياس ضغط مرتفع في المنزل','ارتفاع ضغط دم — يحتاج ضبط جرعة','مراجعة بعد أسبوعين مع قياسات يومية', NOW()-INTERVAL 5 DAY),
(3,3,2,1,'حرارة 38.5 وسعال جاف','التهاب مجرى تنفسي علوي','سوائل وراحة، مراجعة إن استمرت الحرارة', NOW()-INTERVAL 3 DAY),
(4,4,4,2,'فحص دوري','نمو طبيعي ومناسب للعمر','استكمال جدول التطعيم', NOW()-INTERVAL 2 DAY);

INSERT INTO prescriptions (id, medical_record_id, patient_id, doctor_id, instructions, created_at) VALUES
(1,1,3,1,'الراحة وشرب الماء بكثرة', NOW()-INTERVAL 6 DAY),
(2,2,5,3,'تقليل الملح والمشي اليومي 30 دقيقة', NOW()-INTERVAL 5 DAY),
(3,3,2,1,'مراجعة العيادة إن لم تتحسن الحرارة خلال 3 أيام', NOW()-INTERVAL 3 DAY);

INSERT INTO prescription_items (prescription_id, medicine_id, dosage, frequency, duration, notes) VALUES
(1,1,'قرص واحد','3 مرات يوميًا','5 أيام','بعد الأكل'),
(1,9,'كبسولة واحدة','مرة أسبوعيًا','4 أسابيع',NULL),
(2,8,'قرص واحد','مرة يوميًا صباحًا','شهر','قياس الضغط يوميًا'),
(3,1,'قرص واحد','عند الحاجة بحد أقصى 4 مرات','3 أيام',NULL),
(3,10,'ملعقة كبيرة','3 مرات يوميًا','5 أيام',NULL),
(3,6,'قرص واحد','مرة يوميًا قبل النوم','5 أيام',NULL);

INSERT INTO invoices (id, appointment_id, patient_id, doctor_id, subtotal, discount, total, status, issued_at) VALUES
(1,1,3,1,3000,0,3000,'paid',   NOW()-INTERVAL 6 DAY),
(2,2,5,3,6500,500,6000,'partial',NOW()-INTERVAL 5 DAY),
(3,3,2,1,3000,0,3000,'paid',   NOW()-INTERVAL 3 DAY),
(4,4,4,2,4000,0,4000,'unpaid', NOW()-INTERVAL 2 DAY);

INSERT INTO invoice_items (invoice_id, description, quantity, unit_price, line_total) VALUES
(1,'رسوم كشف — طب عام',1,3000,3000),
(2,'رسوم كشف — باطنية',1,5000,5000),
(2,'تحليل سكر تراكمي',1,1500,1500),
(3,'رسوم كشف — طب عام',1,3000,3000),
(4,'رسوم كشف — أطفال',1,4000,4000);

INSERT INTO payments (invoice_id, amount, method, received_by, paid_at) VALUES
(1,3000,'cash',2,NOW()-INTERVAL 6 DAY),
(2,4000,'cash',2,NOW()-INTERVAL 5 DAY),
(3,3000,'card',2,NOW()-INTERVAL 3 DAY);

INSERT INTO audit_logs (user_id, action, entity, entity_id, details) VALUES
(1,'install','system',NULL,'تم إنشاء قاعدة البيانات والبيانات التجريبية');
