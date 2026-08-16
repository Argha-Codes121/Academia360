DROP DATABASE IF EXISTS academia360;
CREATE DATABASE academia360
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE academia360;

CREATE TABLE departments (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    short_name  VARCHAR(20)  NOT NULL,
    admin_id    INT          NULL COMMENT 'FK to users.id — the admin-faculty of this dept',
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB COMMENT='University departments';


CREATE TABLE users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    email         VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('admin','faculty','student') NOT NULL,
    department_id INT          NULL COMMENT 'FK to departments.id',
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    UNIQUE  KEY uq_email    (email),
    INDEX   idx_role        (role),
    INDEX   idx_user_dept   (department_id)
) ENGINE=InnoDB COMMENT='Shared authentication table for all roles';


ALTER TABLE departments
    ADD CONSTRAINT fk_dept_admin
        FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL;


ALTER TABLE users
    ADD CONSTRAINT fk_user_dept
        FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL;


CREATE TABLE courses (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    course_code   VARCHAR(20)  NOT NULL,
    course_name   VARCHAR(150) NOT NULL,
    credit_hours  TINYINT      NOT NULL DEFAULT 3,
    department_id INT          NOT NULL,
    created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_course_code   (course_code),
    INDEX      idx_course_dept  (department_id),
    CONSTRAINT fk_course_dept
        FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
    CONSTRAINT chk_credits CHECK (credit_hours BETWEEN 1 AND 6)
) ENGINE=InnoDB COMMENT='Courses belonging to departments';


CREATE TABLE sections (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    course_id           INT         NOT NULL,
    faculty_id          INT         NULL COMMENT 'Assigned faculty (admin or faculty role)',
    semester            VARCHAR(30) NOT NULL DEFAULT 'Fall 2025',
    section_label       VARCHAR(10) NOT NULL DEFAULT 'A',
    max_seats           INT         NOT NULL DEFAULT 40,
    is_result_published TINYINT(1)  NOT NULL DEFAULT 0,
    policy_locked       TINYINT(1)  NOT NULL DEFAULT 0
        COMMENT 'Locks assessment policy once any marks are entered',
    created_at          TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_section           (course_id, semester, section_label),
    INDEX      idx_section_faculty  (faculty_id),
    CONSTRAINT fk_section_course
        FOREIGN KEY (course_id)  REFERENCES courses(id) ON DELETE CASCADE,
    CONSTRAINT fk_section_faculty
        FOREIGN KEY (faculty_id) REFERENCES users(id)   ON DELETE SET NULL,
    CONSTRAINT chk_max_seats CHECK (max_seats > 0)
) ENGINE=InnoDB COMMENT='Course sections assigned to a faculty with seat limits';


CREATE TABLE enrollments (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    student_id  INT       NOT NULL,
    section_id  INT       NOT NULL,
    enrolled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_enrollment        (student_id, section_id),
    INDEX      idx_enroll_student   (student_id),
    INDEX      idx_enroll_section   (section_id),
    CONSTRAINT fk_enroll_student
        FOREIGN KEY (student_id) REFERENCES users(id)     ON DELETE CASCADE,
    CONSTRAINT fk_enroll_section
        FOREIGN KEY (section_id) REFERENCES sections(id)  ON DELETE CASCADE
) ENGINE=InnoDB COMMENT='Maps students to sections (post-advising enrollments)';


CREATE TABLE assessment_policies (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    section_id       INT          NOT NULL,
    assessment_name  VARCHAR(80)  NOT NULL,
    max_marks        DECIMAL(5,2) NOT NULL,
    assessment_order TINYINT      NOT NULL DEFAULT 1,
    created_at       TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX      idx_policy_section (section_id),
    CONSTRAINT fk_policy_section
        FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE CASCADE,
    CONSTRAINT chk_max_marks CHECK (max_marks > 0)
) ENGINE=InnoDB COMMENT='Per-section assessment structure defined by faculty (total ≤ 100)';


CREATE TABLE assessment_marks (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    enrollment_id   INT          NOT NULL,
    policy_id       INT          NOT NULL,
    marks_obtained  DECIMAL(5,2) NOT NULL DEFAULT 0,
    entered_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mark              (enrollment_id, policy_id),
    INDEX      idx_mark_enrollment  (enrollment_id),
    INDEX      idx_mark_policy      (policy_id),
    CONSTRAINT fk_mark_enrollment
        FOREIGN KEY (enrollment_id) REFERENCES enrollments(id)          ON DELETE CASCADE,
    CONSTRAINT fk_mark_policy
        FOREIGN KEY (policy_id)     REFERENCES assessment_policies(id)  ON DELETE CASCADE
) ENGINE=InnoDB COMMENT='Marks entered by faculty — validated by trigger';


CREATE TABLE results (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    enrollment_id  INT          NOT NULL,
    total_marks    DECIMAL(5,2) NOT NULL,
    percentage     DECIMAL(5,2) NOT NULL,
    grade          VARCHAR(5)   NOT NULL,
    gpa_points     DECIMAL(3,2) NOT NULL,
    published_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_result_enrollment (enrollment_id),
    CONSTRAINT fk_result_enrollment
        FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
) ENGINE=InnoDB COMMENT='Published final results — immutable for students and admins';


DELIMITER //

CREATE FUNCTION fn_get_grade(percentage DECIMAL(5,2))
RETURNS VARCHAR(5)
DETERMINISTIC
COMMENT 'Returns letter grade for a given percentage (80% grading system)'
BEGIN
    
    IF     percentage >= 80 THEN RETURN 'A+';
    ELSEIF percentage >= 75 THEN RETURN 'A';
    ELSEIF percentage >= 70 THEN RETURN 'A-';
    ELSEIF percentage >= 65 THEN RETURN 'B+';
    ELSEIF percentage >= 60 THEN RETURN 'B';
    ELSEIF percentage >= 55 THEN RETURN 'B-';
    ELSEIF percentage >= 50 THEN RETURN 'C+';
    ELSEIF percentage >= 45 THEN RETURN 'C';
    ELSEIF percentage >= 40 THEN RETURN 'D';
    ELSE                         RETURN 'F';
    END IF;
END//

CREATE FUNCTION fn_get_gpa_points(grade VARCHAR(5))
RETURNS DECIMAL(3,2)
DETERMINISTIC
COMMENT 'Returns 4.0-scale GPA points for a letter grade'
BEGIN
    IF     grade = 'A+' THEN RETURN 4.00;
    ELSEIF grade = 'A'  THEN RETURN 3.75;
    ELSEIF grade = 'A-' THEN RETURN 3.50;
    ELSEIF grade = 'B+' THEN RETURN 3.25;
    ELSEIF grade = 'B'  THEN RETURN 3.00;
    ELSEIF grade = 'B-' THEN RETURN 2.75;
    ELSEIF grade = 'C+' THEN RETURN 2.50;
    ELSEIF grade = 'C'  THEN RETURN 2.25;
    ELSEIF grade = 'D'  THEN RETURN 2.00;
    ELSE                     RETURN 0.00;
    END IF;
END//

CREATE TRIGGER trg_validate_marks_insert
BEFORE INSERT ON assessment_marks
FOR EACH ROW
BEGIN
    DECLARE v_max DECIMAL(5,2);
    SELECT max_marks INTO v_max
    FROM assessment_policies
    WHERE id = NEW.policy_id;

    IF NEW.marks_obtained < 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'ERROR: Marks cannot be negative.';
    END IF;
    IF NEW.marks_obtained > v_max THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'ERROR: Marks exceed the maximum allowed for this assessment.';
    END IF;
END//


CREATE TRIGGER trg_validate_marks_update
BEFORE UPDATE ON assessment_marks
FOR EACH ROW
BEGIN
    DECLARE v_max DECIMAL(5,2);
    SELECT max_marks INTO v_max
    FROM assessment_policies
    WHERE id = NEW.policy_id;

    IF NEW.marks_obtained < 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'ERROR: Marks cannot be negative.';
    END IF;
    IF NEW.marks_obtained > v_max THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'ERROR: Marks exceed the maximum allowed for this assessment.';
    END IF;
END//


CREATE TRIGGER trg_seat_check
BEFORE INSERT ON enrollments
FOR EACH ROW
BEGIN
    DECLARE v_enrolled INT;
    DECLARE v_max      INT;

    SELECT COUNT(*) INTO v_enrolled
    FROM enrollments
    WHERE section_id = NEW.section_id;

    SELECT max_seats INTO v_max
    FROM sections
    WHERE id = NEW.section_id;

    IF v_enrolled >= v_max THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'ERROR: Section is full. No available seats.';
    END IF;
END//


CREATE TRIGGER trg_lock_policy_on_first_mark
AFTER INSERT ON assessment_marks
FOR EACH ROW
BEGIN
    DECLARE v_section_id INT;
    SELECT s.id INTO v_section_id
    FROM enrollments e
    JOIN sections s ON s.id = e.section_id
    WHERE e.id = NEW.enrollment_id;

    UPDATE sections
    SET policy_locked = 1
    WHERE id = v_section_id AND policy_locked = 0;
END//

CREATE PROCEDURE sp_publish_section_result(IN p_section_id INT)
BEGIN
    DECLARE v_done        INT          DEFAULT 0;
    DECLARE v_enroll_id   INT;
    DECLARE v_total       DECIMAL(5,2);
    DECLARE v_pct         DECIMAL(5,2);
    DECLARE v_grade       VARCHAR(5);
    DECLARE v_gpa         DECIMAL(3,2);

    
    DECLARE cur CURSOR FOR
        SELECT e.id,
               COALESCE(SUM(am.marks_obtained), 0) AS total
        FROM enrollments e
        LEFT JOIN assessment_marks am ON am.enrollment_id = e.id
        WHERE e.section_id = p_section_id
        GROUP BY e.id;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;

    START TRANSACTION;

    OPEN cur;
    publish_loop: LOOP
        FETCH cur INTO v_enroll_id, v_total;
        IF v_done THEN LEAVE publish_loop; END IF;

        
        SET v_pct   = v_total;
        SET v_grade = fn_get_grade(v_pct);
        SET v_gpa   = fn_get_gpa_points(v_grade);

    
        INSERT INTO results (enrollment_id, total_marks, percentage, grade, gpa_points)
        VALUES (v_enroll_id, v_total, v_pct, v_grade, v_gpa)
        ON DUPLICATE KEY UPDATE
            total_marks  = VALUES(total_marks),
            percentage   = VALUES(percentage),
            grade        = VALUES(grade),
            gpa_points   = VALUES(gpa_points),
            published_at = CURRENT_TIMESTAMP;
    END LOOP;

    CLOSE cur;

    
    UPDATE sections SET is_result_published = 1 WHERE id = p_section_id;

    COMMIT;
END//


CREATE PROCEDURE sp_best_n_quiz(
    IN p_section_id       INT,
    IN p_assessment_prefix VARCHAR(50),
    IN p_best_n           INT
)
BEGIN
    
    WITH ranked_marks AS (
        SELECT
            e.student_id,
            am.marks_obtained,
            ap.max_marks,
            ROW_NUMBER() OVER (
                PARTITION BY e.student_id
                ORDER BY am.marks_obtained DESC
            ) AS rn
        FROM enrollments e
        JOIN assessment_marks am ON am.enrollment_id = e.id
        JOIN assessment_policies ap ON ap.id = am.policy_id
        WHERE e.section_id = p_section_id
          AND ap.assessment_name LIKE CONCAT(p_assessment_prefix, '%')
    ),
    aggregated AS (
        SELECT
            student_id,
            COUNT(*)                                                        AS total_assessments,
            SUM(CASE WHEN rn <= p_best_n THEN marks_obtained ELSE 0 END)   AS best_n_sum,
            ROUND(
                SUM(CASE WHEN rn <= p_best_n THEN marks_obtained ELSE 0 END)
                / LEAST(p_best_n, COUNT(*))
            , 2)                                                            AS best_n_avg,
            SUM(marks_obtained)                                             AS all_sum,
            ROUND(AVG(marks_obtained), 2)                                   AS all_avg,
            GROUP_CONCAT(marks_obtained ORDER BY rn SEPARATOR ', ')         AS marks_desc
        FROM ranked_marks
        GROUP BY student_id
    )
    SELECT
        u.id            AS student_id,
        u.name          AS student_name,
        a.total_assessments,
        a.best_n_sum,
        a.best_n_avg,
        a.all_sum,
        a.all_avg,
        a.marks_desc
    FROM aggregated a
    JOIN users u ON u.id = a.student_id
    ORDER BY a.best_n_sum DESC;
END//


CREATE PROCEDURE sp_section_result_preview(IN p_section_id INT)
BEGIN
    SELECT
        u.id                                        AS student_id,
        u.name                                      AS student_name,
        COALESCE(SUM(am.marks_obtained), 0)         AS total_marks,
        fn_get_grade(COALESCE(SUM(am.marks_obtained), 0)) AS predicted_grade,
        fn_get_gpa_points(
            fn_get_grade(COALESCE(SUM(am.marks_obtained), 0))
        )                                           AS predicted_gpa
    FROM enrollments e
    JOIN users u ON u.id = e.student_id
    LEFT JOIN assessment_marks am ON am.enrollment_id = e.id
    WHERE e.section_id = p_section_id
    GROUP BY u.id, u.name
    ORDER BY total_marks DESC;
END//

DELIMITER ;

CREATE VIEW v_section_marks_summary AS
SELECT
    e.id                                            AS enrollment_id,
    e.student_id,
    e.section_id,
    u.name                                          AS student_name,
    u.email                                         AS student_email,
    COALESCE(SUM(am.marks_obtained), 0)             AS marks_obtained,
    (
        SELECT COALESCE(SUM(ap2.max_marks), 0)
        FROM assessment_policies ap2
        WHERE ap2.section_id = e.section_id
    )                                               AS policy_total_max,
    COALESCE(SUM(am.marks_obtained), 0)             AS percentage,
    fn_get_grade(COALESCE(SUM(am.marks_obtained), 0)) AS predicted_grade
FROM enrollments e
JOIN users u ON u.id = e.student_id
LEFT JOIN assessment_marks am ON am.enrollment_id = e.id
GROUP BY e.id, e.student_id, e.section_id, u.name, u.email;


CREATE VIEW v_student_cgpa AS
SELECT
    e.student_id,
    COUNT(r.id)                                                     AS published_courses,
    SUM(c.credit_hours)                                             AS total_credits,
    ROUND(
        SUM(r.gpa_points * c.credit_hours) / NULLIF(SUM(c.credit_hours), 0)
    , 2)                                                            AS cgpa
FROM results r
JOIN enrollments e ON e.id  = r.enrollment_id
JOIN sections    s ON s.id  = e.section_id
JOIN courses     c ON c.id  = s.course_id
GROUP BY e.student_id;


CREATE VIEW v_dept_sections AS
SELECT
    s.id                                        AS section_id,
    s.section_label,
    s.semester,
    s.max_seats,
    s.is_result_published,
    s.policy_locked,
    c.id                                        AS course_id,
    c.course_code,
    c.course_name,
    c.credit_hours,
    c.department_id,
    d.name                                      AS department_name,
    COALESCE(fac.id, NULL)                      AS faculty_id,
    COALESCE(fac.name, 'Unassigned')            AS faculty_name,
    COUNT(en.id)                                AS enrolled_count
FROM sections s
JOIN courses     c   ON c.id   = s.course_id
JOIN departments d   ON d.id   = c.department_id
LEFT JOIN users  fac ON fac.id = s.faculty_id
LEFT JOIN enrollments en ON en.section_id = s.id
GROUP BY s.id, s.section_label, s.semester, s.max_seats, s.is_result_published,
         s.policy_locked, c.id, c.course_code, c.course_name, c.credit_hours,
         c.department_id, d.name, fac.id, fac.name;


CREATE VIEW v_faculty_sections AS
SELECT
    s.id                                        AS section_id,
    s.section_label,
    s.semester,
    s.max_seats,
    s.is_result_published,
    s.policy_locked,
    s.faculty_id,
    c.id                                        AS course_id,
    c.course_code,
    c.course_name,
    c.credit_hours,
    c.department_id,
    COUNT(e.id)                                 AS enrolled_count,
    (
        SELECT COALESCE(SUM(ap.max_marks), 0)
        FROM assessment_policies ap
        WHERE ap.section_id = s.id
    )                                           AS policy_total
FROM sections s
JOIN courses c ON c.id = s.course_id
LEFT JOIN enrollments e ON e.section_id = s.id
GROUP BY s.id, s.section_label, s.semester, s.max_seats, s.is_result_published,
         s.policy_locked, s.faculty_id, c.id, c.course_code, c.course_name,
         c.credit_hours, c.department_id;


CREATE VIEW v_student_sections AS
SELECT
    e.id                                        AS enrollment_id,
    e.student_id,
    e.section_id,
    s.section_label,
    s.semester,
    s.is_result_published,
    s.faculty_id,
    c.course_code,
    c.course_name,
    c.credit_hours,
    c.department_id,
    COALESCE(fac.name, 'Unassigned')            AS faculty_name,
    r.grade                                     AS published_grade,
    r.gpa_points                                AS published_gpa,
    r.total_marks                               AS published_marks
FROM enrollments e
JOIN sections s     ON s.id  = e.section_id
JOIN courses  c     ON c.id  = s.course_id
LEFT JOIN users fac ON fac.id = s.faculty_id
LEFT JOIN results r  ON r.enrollment_id = e.id;


INSERT INTO departments (name, short_name) VALUES
('Computer Science & Engineering', 'CSE'),
('Electrical & Electronic Engineering', 'EEE'),
('Business Administration', 'BBA');

INSERT INTO courses (course_code, course_name, credit_hours, department_id) VALUES

('CSE101', 'Introduction to Programming',        3, 1),
('CSE201', 'Data Structures & Algorithms',       3, 1),
('CSE301', 'Database Systems',                   3, 1),
('CSE401', 'Software Engineering',               3, 1),
('CSE451', 'Computer Networks',                  3, 1),

('EEE101', 'Circuit Analysis',                   3, 2),
('EEE201', 'Digital Electronics',                3, 2),
('EEE301', 'Signals & Systems',                  3, 2),

('BBA101', 'Principles of Management',           3, 3),
('BBA201', 'Financial Accounting',               3, 3),
('BBA301', 'Business Statistics',                3, 3);


INSERT INTO sections (course_id, faculty_id, semester, section_label, max_seats) VALUES
(1,  NULL, 'Fall 2025', 'A', 40),
(2,  NULL, 'Fall 2025', 'A', 35),
(3,  NULL, 'Fall 2025', 'A', 35),
(4,  NULL, 'Fall 2025', 'A', 30),
(6,  NULL, 'Fall 2025', 'A', 40),
(7,  NULL, 'Fall 2025', 'A', 35),
(9,  NULL, 'Fall 2025', 'A', 40),
(10, NULL, 'Fall 2025', 'A', 40);
