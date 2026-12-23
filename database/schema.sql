-- ============================================================
--  Performance Manager - Esquema de Base de Datos (MySQL/MariaDB)
-- ============================================================
--  Fri, create tables in a fresh database named `performance_manager`.
--  Usado por config/config.php y el instalador install.php.
-- ============================================================

-- ------------------------------------------------------------
--  Planes (SaaS)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS plans (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,                 -- Starter, Business, Professional
    slug VARCHAR(50) NOT NULL UNIQUE,
    price_monthly DECIMAL(10,2) NOT NULL,
    price_yearly DECIMAL(10,2) NOT NULL,
    max_employees INT NOT NULL,
    description VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Empresas (cada empresa es un "tenant" del SaaS)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS companies (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(150),
    phone VARCHAR(30),
    address VARCHAR(255),
    country VARCHAR(60) DEFAULT 'México',
    timezone VARCHAR(60) DEFAULT 'America/Mexico_City',
    logo VARCHAR(255),
    sector VARCHAR(80),
    plan_id INT UNSIGNED,
    status ENUM('pending','trial','active','suspended','inactive') DEFAULT 'pending',
    is_demo TINYINT(1) NOT NULL DEFAULT 0,        -- 1 = empresa de demostracion con datos de ejemplo
    provisioned_by INT UNSIGNED NULL,             -- super admin que dio de alta la empresa
    activated_at DATETIME NULL,                   -- cuando paso de pending a activa
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (plan_id) REFERENCES plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Solicitudes de registro publicas. El alta de una empresa SIEMPRE la hace un
-- super admin: el visitante solo deja sus datos aqui y no crea empresa, usuarios
-- ni suscripciones por su cuenta.
CREATE TABLE IF NOT EXISTS company_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(120) NOT NULL,
    contact_name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL,
    phone VARCHAR(30) NULL,
    country VARCHAR(60) NULL,
    sector VARCHAR(80) NULL,
    employees_estimate INT UNSIGNED NULL,
    interest VARCHAR(30) NULL,                   -- informacion | demostracion | propuesta
    message TEXT NULL,
    status ENUM('new','in_review','converted','discarded') NOT NULL DEFAULT 'new',
    notes TEXT NULL,                              -- seguimiento interno del super admin
    company_id INT UNSIGNED NULL,                 -- empresa creada al convertir la solicitud
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY cr_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Roles / jerarquía de la empresa y del SaaS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS roles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,          -- super_admin, executive, director, ...
    label VARCHAR(60) NOT NULL,
    level INT NOT NULL,                        -- orden jerárquico
    is_company TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Permisos
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS permissions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    module VARCHAR(60) NOT NULL,               -- dashboard, employees, tasks, ...
    name VARCHAR(60) NOT NULL,
    UNIQUE KEY uq_perm (module, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS role_permission (
    role_id INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A company's administrator may only restrict operational permissions below
-- the global role ceiling. No company can edit another company's restrictions.
CREATE TABLE IF NOT EXISTS company_permission_restrictions (
    company_id INT UNSIGNED NOT NULL,
    role_id INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (company_id, role_id, permission_id),
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Usuarios (login de la plataforma)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED,
    role_id INT UNSIGNED,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    avatar VARCHAR(255),
    is_super_admin TINYINT(1) DEFAULT 0,       -- Super Admin (plataforma)
    is_active TINYINT(1) DEFAULT 1,
    email_verified_at TIMESTAMP NULL,
    last_login_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE SET NULL,
    FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Restablecimiento de contraseña (tokens)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS password_resets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    token VARCHAR(255) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    used_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_email (email),
    KEY idx_token (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Verificación de correo (tokens)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS email_verifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token VARCHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY idx_token (token),
    KEY idx_user (user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Suscripciones
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS subscriptions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    plan_id INT UNSIGNED NOT NULL,
    status ENUM('trial','active','past_due','cancelled') DEFAULT 'trial',
    starts_at DATE,
    ends_at DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (plan_id) REFERENCES plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Pagos
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS payments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    subscription_id INT UNSIGNED,
    amount DECIMAL(10,2) NOT NULL,
    concept VARCHAR(120),
    method VARCHAR(40),
    reference VARCHAR(80),
    status ENUM('paid','pending','failed','refunded') DEFAULT 'pending',
    paid_at DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Configuración (clave-valor, ej. credenciales de PayPal)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    skey VARCHAR(60) NOT NULL UNIQUE,
    svalue TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Métodos de pago (configurables por el administrador)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS payment_methods (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    kind VARCHAR(20) NOT NULL DEFAULT 'other',
    enabled TINYINT(1) DEFAULT 1,
    requires_paypal TINYINT(1) DEFAULT 0,
    sort_order INT DEFAULT 0,
    instructions TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Equipo (dueño, colaboradores y desarrollador del proyecto)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS team_members (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role VARCHAR(20) NOT NULL DEFAULT 'colaborador',
    name VARCHAR(120) NOT NULL,
    title VARCHAR(120),
    description TEXT,
    photo TEXT,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Estructura de la empresa
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS departments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    name VARCHAR(80) NOT NULL,
    manager_id INT UNSIGNED NULL,
    parent_id INT UNSIGNED NULL,
    description VARCHAR(255),
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    KEY idx_departments_parent (parent_id),
    KEY idx_departments_active (company_id, is_active),
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS positions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED,
    name VARCHAR(80) NOT NULL,
    level INT DEFAULT 0,                        -- según jerarquía (0 = employee ... 5 = executive)
    responsibilities TEXT,
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Perfiles de puesto (Job Profiles)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS job_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    position_id INT UNSIGNED NOT NULL,
    status ENUM('active','en_revision') DEFAULT 'active',  -- estado del perfil
    general_purpose TEXT,                       -- propósito general del puesto
    key_responsibilities TEXT,                  -- responsabilidades clave
    key_deliverables TEXT,                      -- entregables clave
    core_competencies TEXT,                     -- competencias básicas
    leadership_competencies TEXT,               -- competencias de liderazgo
    performance_indicators TEXT,                -- indicadores de desempeño
    updated_by INT UNSIGNED NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_jobprofile_pos (position_id),
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS job_profile_versions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    profile_id INT UNSIGNED NOT NULL,
    position_id INT UNSIGNED NOT NULL,
    version_number INT UNSIGNED NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    changed_by INT UNSIGNED NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_profile_version (profile_id, version_number),
    KEY idx_profile_company (company_id, position_id),
    FOREIGN KEY (profile_id) REFERENCES job_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- (job_profile_updates se crea despues de `employees`: lo referencia por FK)

-- ------------------------------------------------------------
--  Empleados
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS employees (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED,
    department_id INT UNSIGNED,
    position_id INT UNSIGNED,
    phone VARCHAR(40),                          -- Número de celular del empleado
    sms_enabled TINYINT(1) NOT NULL DEFAULT 0,  -- Recibir notificaciones por SMS
    supervisor_id INT UNSIGNED,                 -- Reporta a (jerarquía)
    hired_at DATE,
    status ENUM('active','in_review','inactive') DEFAULT 'active',
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
    FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Historial de cambios solicitados al perfil de un puesto.
CREATE TABLE IF NOT EXISTS job_profile_updates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    position_id INT UNSIGNED NULL,
    description TEXT NOT NULL,                  -- descripcion de la actualizacion solicitada
    status ENUM('pendiente','aprobado','rechazado') DEFAULT 'pendiente',
    reviewed_by INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    review_note VARCHAR(500),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Performance
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS performance_cycles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    starts_on DATE NOT NULL,
    ends_on DATE NOT NULL,
    status ENUM('borrador','activo','cerrado') NOT NULL DEFAULT 'borrador',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY pc_company (company_id, status),
    CONSTRAINT pc_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS performance_goals (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED NULL,
    parent_goal_id INT UNSIGNED NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT NULL,
    success_measure TEXT NULL,
    due_date DATE NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY pg_cycle (company_id, cycle_id, department_id),
    CONSTRAINT pg_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT pg_cycle_fk FOREIGN KEY (cycle_id) REFERENCES performance_cycles(id) ON DELETE CASCADE,
    CONSTRAINT pg_department_fk FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
    CONSTRAINT pg_parent_fk FOREIGN KEY (parent_goal_id) REFERENCES performance_goals(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS objectives (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id INT UNSIGNED NULL,
    company_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED,
    responsible_id INT UNSIGNED,                -- employee
    title VARCHAR(150) NOT NULL,
    description TEXT,
    progress DECIMAL(5,2) DEFAULT 0,            -- 0..100
    due_date DATE,
    status ENUM('en_curso','en_riesgo','completado','pendiente') DEFAULT 'en_curso',
    performance_goal_id INT UNSIGNED NULL,
    success_measure TEXT NULL,
    created_at DATETIME NULL,
    KEY obj_performance_goal (performance_goal_id),
    CONSTRAINT obj_performance_goal_fk FOREIGN KEY (performance_goal_id) REFERENCES performance_goals(id) ON DELETE SET NULL,
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tasks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id INT UNSIGNED NULL,
    company_id INT UNSIGNED NOT NULL,
    objective_id INT UNSIGNED,
    assignee_id INT UNSIGNED,                   -- employee
    created_by INT UNSIGNED,                    -- employee que asignó/creó la tarea
    title VARCHAR(150) NOT NULL,
    description TEXT,
    acceptance_criteria TEXT NULL,                -- que se espera exactamente del entregable
    evidence_notes TEXT NULL,                     -- evidencia admitida (archivos, enlaces, pruebas)
    priority ENUM('alta','media','baja') DEFAULT 'media',
    status ENUM('pendiente','en_progreso','en_revision','completada') DEFAULT 'pendiente',
    due_date DATE,
    created_at DATETIME NULL,
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (objective_id) REFERENCES objectives(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Requisitos verificables de una tarea. La entrega ligada a la tarea es la
-- evidencia: cada requisito se marca cumple / parcial / no cumple al revisar.
-- Al retirar un requisito se antepone '[retirado] ' a la etiqueta en lugar de
-- borrarlo, de modo que el historial de revisiones previas siga siendo fiel.
CREATE TABLE IF NOT EXISTS task_requirements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    task_id INT UNSIGNED NOT NULL,
    label VARCHAR(200) NOT NULL,
    description VARCHAR(500) NULL,
    is_required TINYINT(1) NOT NULL DEFAULT 0,    -- 1 = indispensable (bloquea la aprobacion)
    evidence_expected VARCHAR(300) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY tr_task (task_id),
    KEY tr_company (company_id),
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Reapertura de una tarea cerrada: queda a decision de quien administra y se
-- registra aparte para no alterar las notas ya emitidas.
CREATE TABLE IF NOT EXISTS task_reaperturas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    task_id INT UNSIGNED NOT NULL,
    company_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    reason TEXT NULL,
    status ENUM('pendiente','aprobada','denegada') NOT NULL DEFAULT 'pendiente',
    points ENUM('otorgar','quitar') NULL,
    requested_at DATETIME NULL,
    reviewed_at DATETIME NULL,
    reviewer_id INT UNSIGNED NULL,
    KEY task_id (task_id),
    KEY company_id (company_id),
    KEY employee_id (employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Recordatorios de vencimiento enviados al responsable de una tarea.
CREATE TABLE IF NOT EXISTS task_reminders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    task_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    kind VARCHAR(20) NOT NULL,
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rem (task_id, user_id, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cambios de alcance o de fecha de una tarea, con el motivo y quien los autorizo.
-- No altera notas ya cerradas: solo documenta lo que ocurrio.
CREATE TABLE IF NOT EXISTS task_scope_changes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    task_id INT UNSIGNED NOT NULL,
    field_name VARCHAR(40) NOT NULL,              -- due_date | acceptance_criteria | evidence_notes | requirements
    old_value TEXT NULL,
    new_value TEXT NULL,
    reason VARCHAR(300) NULL,
    changed_by_user_id INT UNSIGNED NULL,
    authorized_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY tsc_task (task_id),
    KEY tsc_company (company_id),
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS evaluation_types (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL                    -- Desempeño trimestral, Evaluación 360°, ...
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS evaluations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    primary_assignment_id INT UNSIGNED NULL,
    company_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    type_id INT UNSIGNED,
    evaluator_id INT UNSIGNED,
    cycle_id INT UNSIGNED NULL,
    period VARCHAR(20),                          -- e.g. Q2 2026
    score DECIMAL(5,2) NULL,                     -- Calificación final (0-100)
    auto_score DECIMAL(5,2) NULL,                -- Componente automático (cumplimiento de asignaciones, 0-100)
    evaluator_score DECIMAL(5,2) NULL,           -- Componente del evaluador (0-100)
    status ENUM('pendiente','programada','en_progreso','completada') DEFAULT 'pendiente',
    completed_at DATETIME NULL,
    KEY idx_evaluation_completed (company_id, completed_at),
    KEY ev_cycle (company_id, cycle_id),
    CONSTRAINT ev_cycle_fk FOREIGN KEY (cycle_id) REFERENCES performance_cycles(id) ON DELETE SET NULL,
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (type_id) REFERENCES evaluation_types(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS evaluation_acknowledgements (
    evaluation_id INT UNSIGNED NOT NULL PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    acknowledged_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_eval_ack_company (company_id, employee_id),
    FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS evaluation_versions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    evaluation_id INT UNSIGNED NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    change_reason VARCHAR(30) NOT NULL,
    changed_by INT UNSIGNED NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_evaluation_versions (company_id, evaluation_id, id),
    FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS competencies (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    name VARCHAR(80) NOT NULL,
    type ENUM('blanda','tecnica') DEFAULT 'blanda',
    description VARCHAR(255),
    evaluated_by VARCHAR(100),
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS competency_scores (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id INT UNSIGNED NOT NULL,
    competency_id INT UNSIGNED NOT NULL,
    score DECIMAL(5,2) NOT NULL,
    evaluated_at DATE,
    UNIQUE KEY uq_emp_comp (employee_id, competency_id),
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (competency_id) REFERENCES competencies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Competencias clave asociadas a cada puesto.
CREATE TABLE IF NOT EXISTS position_competencies (
    position_id INT UNSIGNED NOT NULL,
    competency_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (position_id, competency_id),
    KEY idx_comp (competency_id),
    FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE CASCADE,
    FOREIGN KEY (competency_id) REFERENCES competencies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS deliverables (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id INT UNSIGNED NULL,
    company_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    reviewer_id INT UNSIGNED,
    task_id INT UNSIGNED,
    objective_id INT UNSIGNED,
    title VARCHAR(150) NOT NULL,
    description TEXT,
    file_path VARCHAR(255),
    file_name VARCHAR(255),
    due_date DATE,                                -- plazo vigente (se actualiza al acordar correccion)
    original_due_date DATE NULL,                  -- plazo original pactado, nunca se reescribe
    correction_due_date DATE NULL,                -- plazo acordado tras una devolucion
    delivered_at DATE,
    response_days DECIMAL(5,2) NULL,
    feedback TEXT,
    score_quality DECIMAL(5,2) NULL,              -- 0..100 - Calidad del trabajo (30%)
    score_compliance DECIMAL(5,2) NULL,           -- 0..100 - Cumplimiento de lo solicitado (35%)
    score_punctuality DECIMAL(5,2) NULL,          -- 0..100 - Entrega dentro del plazo acordado (20%)
    final_score DECIMAL(5,2) NULL,                -- Nota ponderada definitiva (0..100). NULL = sin calificacion o devolucion
    classification VARCHAR(20) NULL,              -- excelente | muy_bueno | cumple | requiere_mejora
    evaluation_kind VARCHAR(20) NULL,             -- definitiva | provisional (la provisional no cuenta en el desempeño)
    methodology TEXT NULL,                        -- snapshot de la rubrica y politica con que se califico
    submitted_at DATETIME NULL,
    reviewed_at DATETIME NULL,
    review_round INT UNSIGNED NOT NULL DEFAULT 0, -- Numero de revisiones registradas
    reviewer_user_id INT UNSIGNED,                -- Usuario que realizo la ultima revision
    status ENUM('pendiente','entregado','aprobado','rechazado','completada') DEFAULT 'pendiente',
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE SET NULL,
    FOREIGN KEY (objective_id) REFERENCES objectives(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Historial de revisiones de cada entrega: una fila por revision
-- (se conserva al volver a entregar; nunca se sobrescribe).
CREATE TABLE IF NOT EXISTS deliverable_reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    deliverable_id INT UNSIGNED NOT NULL,
    reviewer_employee_id INT UNSIGNED,            -- empleado que reviso
    reviewer_user_id INT UNSIGNED,                -- usuario que reviso
    decision ENUM('aprobar','devolver') NOT NULL DEFAULT 'aprobar',
    attempt INT UNSIGNED NOT NULL DEFAULT 1,      -- numero de revision de la entrega (informativo, no descuenta puntos)
    score_quality DECIMAL(5,2) NULL,              -- 0..100 - Calidad del trabajo (30%)
    score_compliance DECIMAL(5,2) NULL,           -- 0..100 - Cumplimiento de lo solicitado (35%)
    score_punctuality DECIMAL(5,2) NULL,          -- 0..100 - Entrega dentro del plazo acordado (20%)
    evidence_score DECIMAL(5,2) NULL,             -- 0..100 - Evidencia aportada (15%)
    level_compliance VARCHAR(20) NULL,            -- clave de nivel elegida: sobresaliente|satisfactorio|parcial|insuficiente|no_cumple
    level_quality VARCHAR(20) NULL,
    level_evidence VARCHAR(20) NULL,
    final_score DECIMAL(5,2) NULL,                -- nota ponderada (NULL si no se califico)
    classification VARCHAR(20) NULL,              -- excelente | muy_bueno | cumple | requiere_mejora
    methodology TEXT NULL,                        -- snapshot: rubrica, pesos y politica vigentes al calificar
    punctuality_applicable TINYINT(1) NOT NULL DEFAULT 1,  -- 0 = sin penalizacion: su peso se redistribuye
    punctuality_basis VARCHAR(40) NULL,           -- plazo_original | plazo_correccion | no_aplica
    late_days DECIMAL(6,2) NULL,                  -- dias de atraso frente al plazo medido
    review_wait_days DECIMAL(6,2) NULL,           -- dias entre entrega y revision (informativo)
    due_date_snapshot DATE NULL,                  -- fecha contra la que se midio la puntualidad
    correction_due_date DATE NULL,                -- plazo acordado en la devolucion
    provisional TINYINT(1) NOT NULL DEFAULT 0,    -- 1 = nota orientativa de una devolucion, no completa la tarea ni cuenta
    requirements_ok TINYINT(1) NOT NULL DEFAULT 1,
    requirements_pending TEXT NULL,               -- requisitos indispensables no cumplidos
    redistribution_note VARCHAR(255) NULL,        -- como se repartio el peso de la puntualidad
    feedback TEXT,                                -- comentario del revisor
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY dr_deliverable (deliverable_id),
    KEY dr_company (company_id),
    KEY dr_reviewer (reviewer_user_id),
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (deliverable_id) REFERENCES deliverables(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Como quedo verificado cada requisito en una revision concreta.
CREATE TABLE IF NOT EXISTS deliverable_review_requirements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    review_id INT UNSIGNED NOT NULL,
    requirement_id INT UNSIGNED NULL,             -- NULL si el requisito fue retirado despues
    label VARCHAR(200) NULL,                      -- copia del texto al momento de revisar
    is_required TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('cumple','parcial','no_cumple') NOT NULL DEFAULT 'cumple',
    note VARCHAR(300) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY drr_review (review_id),
    KEY drr_company (company_id),
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (review_id) REFERENCES deliverable_reviews(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Comunicación
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS conversations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    title VARCHAR(120),
    type ENUM('direct','group') DEFAULT 'direct',
    status ENUM('activa','pendiente','rechazada') NOT NULL DEFAULT 'activa',
    task_id INT UNSIGNED,                       -- conversación ligada a una tarea
    deliverable_id INT UNSIGNED,                -- conversación ligada a un entregable
    objective_id INT UNSIGNED,                  -- conversación ligada a un objetivo
    requester_id INT UNSIGNED,                  -- user que solicitó (cruzando otra área)
    request_reason VARCHAR(255),                -- motivo de la solicitud
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE SET NULL,
    FOREIGN KEY (deliverable_id) REFERENCES deliverables(id) ON DELETE SET NULL,
    FOREIGN KEY (objective_id) REFERENCES objectives(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS conversation_participants (
    conversation_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (conversation_id, user_id),
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT UNSIGNED NOT NULL,
    sender_id INT UNSIGNED NOT NULL,
    body TEXT NOT NULL,
    attachment_type ENUM('image','file') NULL,    -- tipo de adjunto, si el mensaje lleva uno
    attachment_path VARCHAR(255) NULL,
    attachment_name VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    body VARCHAR(255),
    icon VARCHAR(40),
    target_url VARCHAR(255) NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
--  Jerarquía de roles (valores base)
-- ------------------------------------------------------------
INSERT INTO roles (name, label, level, is_company) VALUES
  ('super_admin',      'Super Admin',        6, 0),
  ('executive',        'Executive',          5, 1),
  ('director',         'Director',           4, 1),
  ('department_manager','Department Manager',3, 1),
  ('project_leader',   'Project Leader',     2, 1),
  ('manager',          'Manager',            1, 1),
  ('employee',         'Employee',           0, 1)
ON DUPLICATE KEY UPDATE label = VALUES(label), level = VALUES(level);

-- Planes base
INSERT INTO plans (name, slug, price_monthly, price_yearly, max_employees, description) VALUES
  ('Starter',     'starter',      9.99,  7.99,  10,  'Para equipos pequeños'),
  ('Business',    'business',     29.99, 23.99, 50,  'Gestión completa del desempeño'),
  ('Professional','professional', 59.99, 47.99, 150, 'Métricas y controles avanzados')
ON DUPLICATE KEY UPDATE price_monthly = VALUES(price_monthly), price_yearly = VALUES(price_yearly);

-- Tipos de evaluación base
INSERT INTO evaluation_types (name) VALUES
  ('Desempeño trimestral'),
  ('Evaluación 360°'),
  ('Revisión de competencias')
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- ------------------------------------------------------------
--  Catálogo de permisos
-- ------------------------------------------------------------
INSERT INTO permissions (module, name) VALUES
  ('dashboard',       'ver'),
  ('organizacion',    'ver'),   ('organizacion',    'gestionar'),
  ('departamentos',   'ver'),   ('departamentos',   'gestionar'),
  ('puestos',         'ver'),   ('puestos',         'gestionar'),
  ('empleados',       'ver'),   ('empleados',       'crear'),  ('empleados', 'editar'),  ('empleados', 'eliminar'),
  ('usuarios',        'ver'),   ('usuarios',        'gestionar'),
  ('roles',           'gestionar'),
  ('permisos',        'gestionar'),
  ('tareas',          'ver'),   ('tareas', 'crear'),   ('tareas', 'editar'),   ('tareas', 'eliminar'),   ('tareas', 'asignar'),
  ('objetivos',       'ver'),   ('objetivos', 'crear'),('objetivos', 'editar'),('objetivos', 'eliminar'),('objetivos', 'asignar'),
  ('entregables',     'ver'),   ('entregables', 'crear'), ('entregables', 'revisar'), ('entregables', 'descargar'),
  ('evaluaciones',    'ver'),   ('evaluaciones', 'crear'), ('evaluaciones', 'calificar'),
  ('competencias',    'ver'),   ('competencias', 'gestionar'),
  ('reportes',        'ver'),   ('reportes', 'exportar'),
  ('conversaciones',  'ver'),   ('conversaciones', 'enviar'),
  ('suscripcion',     'gestionar'),
  ('configuracion',   'ver'),   ('configuracion', 'gestionar'),
  ('equipo',          'ver'),   ('equipo', 'gestionar')
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Super Admin: todos los permisos; Executive: permisos operativos de empresa.
INSERT INTO role_permission (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'super_admin'
   OR (r.name = 'executive' AND NOT (p.module IN ('roles','permisos','equipo','suscripcion') AND p.name = 'gestionar'))
ON DUPLICATE KEY UPDATE role_id = VALUES(role_id);

-- Director
INSERT INTO role_permission (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'director'
  AND (p.module, p.name) IN (
    ('dashboard','ver'),('organizacion','ver'),('organizacion','gestionar'),
    ('departamentos','ver'),('departamentos','gestionar'),('puestos','ver'),('puestos','gestionar'),
    ('empleados','ver'),('empleados','crear'),('empleados','editar'),
    ('tareas','ver'),('tareas','crear'),('tareas','editar'),('tareas','eliminar'),('tareas','asignar'),
    ('objetivos','ver'),('objetivos','crear'),('objetivos','editar'),('objetivos','eliminar'),('objetivos','asignar'),
    ('entregables','ver'),('entregables','crear'),('entregables','revisar'),('entregables','descargar'),
    ('evaluaciones','ver'),('evaluaciones','crear'),('evaluaciones','calificar'),
    ('competencias','ver'),('competencias','gestionar'),
    ('reportes','ver'),('reportes','exportar'),('conversaciones','ver'),('conversaciones','enviar'),
    ('configuracion','ver')
  );

-- Department Manager
INSERT INTO role_permission (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'department_manager'
  AND (p.module, p.name) IN (
    ('dashboard','ver'),('organizacion','ver'),('departamentos','ver'),('departamentos','gestionar'),
    ('puestos','ver'),
    ('empleados','ver'),('empleados','crear'),('empleados','editar'),
    ('tareas','ver'),('tareas','crear'),('tareas','editar'),('tareas','asignar'),
    ('objetivos','ver'),('objetivos','crear'),('objetivos','editar'),('objetivos','asignar'),
    ('entregables','ver'),('entregables','crear'),('entregables','revisar'),('entregables','descargar'),
    ('evaluaciones','ver'),('evaluaciones','calificar'),
    ('competencias','ver'),
    ('reportes','ver'),('conversaciones','ver'),('conversaciones','enviar'),
    ('configuracion','ver')
  );

-- Project Leader
INSERT INTO role_permission (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'project_leader'
  AND (p.module, p.name) IN (
    ('dashboard','ver'),('organizacion','ver'),('departamentos','ver'),('puestos','ver'),
    ('empleados','ver'),
    ('tareas','ver'),('tareas','crear'),('tareas','editar'),('tareas','asignar'),
    ('objetivos','ver'),('objetivos','crear'),('objetivos','editar'),('objetivos','asignar'),
    ('entregables','ver'),('entregables','crear'),('entregables','revisar'),('entregables','descargar'),
    ('evaluaciones','ver'),
    ('competencias','ver'),
    ('reportes','ver'),('conversaciones','ver'),('conversaciones','enviar'),
    ('configuracion','ver')
  );

-- Manager
INSERT INTO role_permission (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'manager'
  AND (p.module, p.name) IN (
    ('dashboard','ver'),
    ('tareas','ver'),('tareas','editar'),('tareas','asignar'),
    ('objetivos','ver'),
    ('entregables','ver'),('entregables','descargar'),
    ('evaluaciones','ver'),
    ('competencias','ver'),
    ('conversaciones','ver'),('conversaciones','enviar'),
    ('configuracion','ver')
  );

-- Employee
INSERT INTO role_permission (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'employee'
  AND (p.module, p.name) IN (
    ('dashboard','ver'),
    ('tareas','ver'),
    ('objetivos','ver'),
    ('entregables','ver'),('entregables','descargar'),
    ('evaluaciones','ver'),
    ('competencias','ver'),
    ('conversaciones','ver'),('conversaciones','enviar'),
    ('configuracion','ver')
  );

-- ------------------------------------------------------------
-- Bitácora de mensajes SMS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sms_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    phone VARCHAR(40),
    message VARCHAR(255) NOT NULL,
    delivered TINYINT(1) NOT NULL DEFAULT 0,
    provider VARCHAR(20),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Noticias y comunicados
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS news (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    slug VARCHAR(220) NOT NULL,
    excerpt TEXT NULL,
    content TEXT NOT NULL,
    image VARCHAR(255) NULL,
    external_url VARCHAR(255) NULL,
    category VARCHAR(60) NOT NULL DEFAULT 'COMUNICADO',
    author_id INT UNSIGNED NOT NULL,
    published_at DATETIME NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'published',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slug (slug),
    KEY idx_status_published (status, published_at),
    CONSTRAINT fk_news_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Comentarios de noticias (user_id NULL = visitante)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS comments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    news_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    guest_name VARCHAR(120) NULL,
    content TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'approved',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_news (news_id),
    KEY idx_status (status),
    KEY idx_user (user_id),
    CONSTRAINT fk_comment_news FOREIGN KEY (news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_comment_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- ------------------------------------------------------------
--  Metodología de evaluación por empresa
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS scoring_config (
    company_id INT UNSIGNED PRIMARY KEY,
    weight_tasks DECIMAL(5,2) NOT NULL DEFAULT 40.00,
    weight_objectives DECIMAL(5,2) NOT NULL DEFAULT 35.00,
    weight_deliverables DECIMAL(5,2) NOT NULL DEFAULT 25.00,
    weight_assignments DECIMAL(5,2) NOT NULL DEFAULT 60.00,
    max_score INT NOT NULL DEFAULT 100,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    -- Política de puntualidad. 'sin_penalizacion' es el valor seguro inicial:
    -- la puntualidad no penaliza y su peso se redistribuye entre los demás
    -- criterios. Activar 'binaria' o 'proporcional' es una decision del cliente.
    punctuality_policy VARCHAR(30) NOT NULL DEFAULT 'sin_penalizacion',  -- sin_penalizacion | binaria | proporcional
    punctuality_grace_days INT NOT NULL DEFAULT 0,   -- dias de tolerancia antes de descontar
    punctuality_step_points DECIMAL(5,2) NOT NULL DEFAULT 10.00, -- puntos por dia tarde (proporcional)
    punctuality_min DECIMAL(5,2) NOT NULL DEFAULT 0.00,            -- piso de la nota de puntualidad
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Auditoría de acciones sensibles (login, altas/bajas/cambios)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS audit_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    company_id INT UNSIGNED NULL,
    action VARCHAR(64) NOT NULL,
    detail VARCHAR(500) NULL,
    ip VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_user (user_id),
    KEY idx_company (company_id),
    KEY idx_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS user_access_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_token CHAR(48) NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    company_id INT UNSIGNED NULL,
    started_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    ended_at DATETIME NULL,
    UNIQUE KEY uq_access_session_token (session_token),
    KEY idx_access_company_started (company_id, started_at),
    KEY idx_access_user_started (user_id, started_at),
    KEY idx_access_live (company_id, ended_at, last_seen_at),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS employee_assignments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED NULL,
    position_id INT UNSIGNED NULL,
    supervisor_id INT UNSIGNED NULL,
    context_role ENUM('member','department_manager','project_leader') NOT NULL DEFAULT 'member',
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    primary_employee_id INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN is_primary = 1 THEN employee_id ELSE NULL END) STORED,
    allocation_percent DECIMAL(5,2) NOT NULL DEFAULT 100.00,
    start_date DATE NULL,
    end_date DATE NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY ea_one_primary (primary_employee_id),
    KEY ea_company (company_id),
    KEY ea_employee (employee_id),
    KEY ea_department (department_id),
    KEY ea_position (position_id),
    KEY ea_supervisor (supervisor_id),
    CONSTRAINT ea_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT ea_employee_fk FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT ea_department_fk FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
    CONSTRAINT ea_position_fk FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE SET NULL,
    CONSTRAINT ea_supervisor_fk FOREIGN KEY (supervisor_id) REFERENCES employees(id) ON DELETE SET NULL,
    CONSTRAINT ea_allocation CHECK (allocation_percent >= 0 AND allocation_percent <= 100),
    CONSTRAINT ea_primary_flag CHECK (is_primary IN (0,1)),
    CONSTRAINT ea_dates CHECK (end_date IS NULL OR start_date IS NULL OR end_date >= start_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Acuerdo del plan individual, revisión superior y constancia de recepción.
CREATE TABLE IF NOT EXISTS performance_plan_agreements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    assignment_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    manager_user_id INT UNSIGNED NOT NULL,
    reviewer_user_id INT UNSIGNED NULL,
    plan_summary TEXT NOT NULL,
    success_measures TEXT NOT NULL,
    status ENUM('submitted','changes_requested','approved','acknowledged') NOT NULL DEFAULT 'submitted',
    reviewer_comment TEXT NULL,
    employee_comment TEXT NULL,
    submitted_at DATETIME NOT NULL,
    reviewed_at DATETIME NULL,
    acknowledged_at DATETIME NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY ppa_assignment_cycle (company_id,cycle_id,assignment_id),
    KEY ppa_employee (company_id,employee_id),
    KEY ppa_reviewer (company_id,reviewer_user_id,status),
    CONSTRAINT ppa_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT ppa_cycle_fk FOREIGN KEY (cycle_id) REFERENCES performance_cycles(id) ON DELETE CASCADE,
    CONSTRAINT ppa_assignment_fk FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE,
    CONSTRAINT ppa_employee_fk FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT ppa_manager_fk FOREIGN KEY (manager_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT ppa_reviewer_fk FOREIGN KEY (reviewer_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seguimientos de desempeño por empleado y asignación.
CREATE TABLE IF NOT EXISTS performance_checkins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    assignment_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    manager_user_id INT UNSIGNED NOT NULL,
    held_on DATE NOT NULL,
    achievements TEXT NULL,
    obstacles TEXT NULL,
    agreements TEXT NOT NULL,
    next_steps TEXT NULL,
    next_date DATE NULL,
    employee_comment TEXT NULL,
    acknowledged_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY pck_company_cycle (company_id, cycle_id, held_on),
    KEY pck_employee (company_id, employee_id, assignment_id),
    CONSTRAINT pck_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT pck_cycle_fk FOREIGN KEY (cycle_id) REFERENCES performance_cycles(id) ON DELETE CASCADE,
    CONSTRAINT pck_assignment_fk FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE,
    CONSTRAINT pck_employee_fk FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT pck_manager_fk FOREIGN KEY (manager_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Perfil real de cada empleado en cada asignación de departamento/puesto.
CREATE TABLE IF NOT EXISTS performance_behaviors (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    assignment_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    competency_id INT UNSIGNED NULL,
    title VARCHAR(150) NOT NULL,
    expectation TEXT NOT NULL,
    importance_reason TEXT NULL,
    employee_decision ENUM('pendiente','aceptado','revisar') NOT NULL DEFAULT 'pendiente',
    employee_comment TEXT NULL,
    responded_at DATETIME NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY pb_cycle_employee (company_id,cycle_id,employee_id,assignment_id),
    KEY pb_competency (competency_id),
    CONSTRAINT pb_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT pb_cycle_fk FOREIGN KEY (cycle_id) REFERENCES performance_cycles(id) ON DELETE CASCADE,
    CONSTRAINT pb_assignment_fk FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE,
    CONSTRAINT pb_employee_fk FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT pb_competency_fk FOREIGN KEY (competency_id) REFERENCES competencies(id) ON DELETE SET NULL,
    CONSTRAINT pb_creator_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Perfil real de cada empleado en cada asignación de departamento/puesto.
CREATE TABLE IF NOT EXISTS evaluation_cycle_reviews (
    evaluation_id INT UNSIGNED NOT NULL PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    results_summary TEXT NOT NULL,
    behavior_summary TEXT NOT NULL,
    development_actions TEXT NOT NULL,
    manager_notes TEXT NULL,
    updated_by INT UNSIGNED NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ecr_company (company_id),
    CONSTRAINT ecr_evaluation_fk FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE,
    CONSTRAINT ecr_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT ecr_editor_fk FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS evaluation_behavior_reviews (
    evaluation_id INT UNSIGNED NOT NULL,
    behavior_id INT UNSIGNED NOT NULL,
    behavior_title VARCHAR(150) NOT NULL,
    expectation_snapshot TEXT NOT NULL,
    rating ENUM('sobresaliente','satisfactorio','por_mejorar') NOT NULL,
    evidence TEXT NOT NULL,
    PRIMARY KEY (evaluation_id,behavior_id),
    CONSTRAINT ebr_evaluation_fk FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE,
    CONSTRAINT ebr_behavior_fk FOREIGN KEY (behavior_id) REFERENCES performance_behaviors(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS evaluation_finalizations (
    evaluation_id INT UNSIGNED NOT NULL PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    manager_user_id INT UNSIGNED NOT NULL,
    reviewer_user_id INT UNSIGNED NULL,
    status ENUM('submitted','changes_requested','approved','meeting_recorded','employee_responded','closed') NOT NULL DEFAULT 'submitted',
    reviewer_comment TEXT NULL,
    reviewed_at DATETIME NULL,
    meeting_on DATE NULL,
    meeting_summary TEXT NULL,
    employee_comment TEXT NULL,
    employee_responded_at DATETIME NULL,
    manager_closed_at DATETIME NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ef_company_status (company_id,status),
    KEY ef_reviewer (company_id,reviewer_user_id,status),
    CONSTRAINT ef_evaluation_fk FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE,
    CONSTRAINT ef_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT ef_manager_fk FOREIGN KEY (manager_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT ef_reviewer_fk FOREIGN KEY (reviewer_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS evaluation_development_actions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    evaluation_id INT UNSIGNED NOT NULL,
    assignment_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    title VARCHAR(200) NOT NULL,
    category ENUM('tecnica','conductual','liderazgo','resultados') NOT NULL,
    responsible_user_id INT UNSIGNED NOT NULL,
    due_on DATE NOT NULL,
    status ENUM('planificada','en_progreso','completada') NOT NULL DEFAULT 'planificada',
    progress_note TEXT NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY eda_employee (company_id,employee_id,status),
    KEY eda_evaluation (company_id,evaluation_id),
    CONSTRAINT eda_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT eda_evaluation_fk FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE,
    CONSTRAINT eda_assignment_fk FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE,
    CONSTRAINT eda_employee_fk FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT eda_responsible_fk FOREIGN KEY (responsible_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT eda_creator_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Perfil real de cada empleado en cada asignación de departamento/puesto.
CREATE TABLE IF NOT EXISTS employee_job_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    assignment_id INT UNSIGNED NOT NULL,
    position_id INT UNSIGNED NULL,
    general_purpose TEXT NULL,
    key_responsibilities TEXT NULL,
    key_deliverables TEXT NULL,
    core_competencies TEXT NULL,
    leadership_competencies TEXT NULL,
    performance_indicators TEXT NULL,
    updated_by INT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY ejp_assignment (assignment_id),
    KEY ejp_company_employee (company_id, employee_id),
    CONSTRAINT ejp_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT ejp_employee_fk FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT ejp_assignment_fk FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE,
    CONSTRAINT ejp_position_fk FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE SET NULL,
    CONSTRAINT ejp_editor_fk FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS employee_job_profile_versions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    profile_id INT UNSIGNED NOT NULL,
    assignment_id INT UNSIGNED NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    changed_by INT UNSIGNED NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ejpv_profile (profile_id, changed_at),
    FOREIGN KEY (profile_id) REFERENCES employee_job_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS employee_job_profile_reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    profile_id INT UNSIGNED NOT NULL,
    assignment_id INT UNSIGNED NOT NULL,
    reviewed_by INT UNSIGNED NOT NULL,
    reviewed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    next_review_on DATE NOT NULL,
    employee_acknowledged_at DATETIME NULL,
    employee_comment TEXT NULL,
    snapshot_json LONGTEXT NOT NULL,
    KEY ejpr_assignment (company_id, assignment_id, reviewed_at),
    FOREIGN KEY (profile_id) REFERENCES employee_job_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS performance_checkin_reminders (
    company_id INT UNSIGNED NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    assignment_id INT UNSIGNED NOT NULL,
    due_on DATE NOT NULL,
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (company_id, cycle_id, assignment_id, due_on),
    FOREIGN KEY (cycle_id) REFERENCES performance_cycles(id) ON DELETE CASCADE,
    FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS evaluation_contributors (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 company_id INT UNSIGNED NOT NULL,
 evaluation_id INT UNSIGNED NOT NULL,
 assignment_id INT UNSIGNED NOT NULL,
 evaluator_employee_id INT UNSIGNED NOT NULL,
 objective_score DECIMAL(5,2) NULL,
 deliverable_score DECIMAL(5,2) NULL,
 competency_score DECIMAL(5,2) NULL,
 comments TEXT NULL,
 status ENUM('draft','submitted') NOT NULL DEFAULT 'draft',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY ec_contribution (evaluation_id, assignment_id, evaluator_employee_id),
 KEY ec_company (company_id),
 FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
 FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE,
 FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE,
 FOREIGN KEY (evaluator_employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Avance personal de tareas y entregables, independiente de su aprobación.
CREATE TABLE IF NOT EXISTS work_progress (
    company_id INT NOT NULL,
    employee_id INT NOT NULL,
    resource_type VARCHAR(20) NOT NULL,
    resource_id INT NOT NULL,
    progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (company_id, employee_id, resource_type, resource_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Actividades que aportan partes iguales al avance del entregable principal.
CREATE TABLE IF NOT EXISTS deliverable_activities (
 id INT AUTO_INCREMENT PRIMARY KEY,
 company_id INT NOT NULL,
 deliverable_id INT NOT NULL,
 resource_type VARCHAR(20) NOT NULL,
 resource_id INT NOT NULL,
 UNIQUE KEY unique_activity (company_id,deliverable_id,resource_type,resource_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Entregable principal vigente; las tareas conservan su entrega y revisión existentes.
CREATE TABLE IF NOT EXISTS continuous_deliverables (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 company_id INT UNSIGNED NOT NULL,
 employee_id INT UNSIGNED NOT NULL,
 assignment_id INT UNSIGNED NULL,
 title VARCHAR(150) NOT NULL,
 description TEXT NULL,
 created_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 UNIQUE KEY uq_continuous_owner (company_id,employee_id),
 KEY idx_continuous_assignment (assignment_id),
 FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
 FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS continuous_deliverable_tasks (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 company_id INT UNSIGNED NOT NULL,
 continuous_deliverable_id INT UNSIGNED NOT NULL,
 task_id INT UNSIGNED NOT NULL,
 is_required TINYINT(1) NOT NULL DEFAULT 1,
 linked_by INT UNSIGNED NOT NULL,
 linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_continuous_task (company_id,task_id),
 KEY idx_continuous_parent (continuous_deliverable_id),
 FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
 FOREIGN KEY (continuous_deliverable_id) REFERENCES continuous_deliverables(id) ON DELETE CASCADE,
 FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS continuous_deliverable_objectives (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 company_id INT UNSIGNED NOT NULL,
 continuous_deliverable_id INT UNSIGNED NOT NULL,
 objective_id INT UNSIGNED NOT NULL,
 linked_by INT UNSIGNED NOT NULL,
 linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_continuous_objective (company_id, objective_id),
 KEY idx_continuous_objective_parent (continuous_deliverable_id),
 FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
 FOREIGN KEY (continuous_deliverable_id) REFERENCES continuous_deliverables(id) ON DELETE CASCADE,
 FOREIGN KEY (objective_id) REFERENCES objectives(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS auth_attempt_windows (
    bucket CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    attempts INT UNSIGNED NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    INDEX idx_auth_expiry (expires_at)
) ENGINE=InnoDB;
