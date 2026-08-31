-- Initial relational schema for Taller App.
-- Target: MySQL 8.0+ (InnoDB, utf8mb4).
-- Apply this migration to an empty application database.

SET NAMES utf8mb4;

CREATE TABLE roles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE permissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(100) NOT NULL,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    UNIQUE KEY uq_permissions_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_permissions (
    role_id BIGINT UNSIGNED NOT NULL,
    permission_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_role_permissions_role FOREIGN KEY (role_id) REFERENCES roles (id),
    CONSTRAINT fk_role_permissions_permission FOREIGN KEY (permission_id) REFERENCES permissions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    surname VARCHAR(150) NULL,
    email VARCHAR(255) NULL,
    password_hash VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_roles (
    user_id BIGINT UNSIGNED NOT NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, role_id),
    CONSTRAINT fk_user_roles_user FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT fk_user_roles_role FOREIGN KEY (role_id) REFERENCES roles (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE clients (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(150) NOT NULL,
    document_number VARCHAR(20) NULL,
    phone VARCHAR(30) NOT NULL,
    email VARCHAR(255) NULL,
    address VARCHAR(255) NULL,
    postal_code VARCHAR(15) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_clients_document_number (document_number),
    KEY idx_clients_name (last_name, first_name),
    KEY idx_clients_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vehicles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    registration_plate VARCHAR(20) NOT NULL,
    make VARCHAR(100) NULL,
    model VARCHAR(100) NULL,
    vin VARCHAR(17) NULL,
    current_mileage INT UNSIGNED NULL,
    fuel_type VARCHAR(50) NULL,
    engine_displacement_cc INT UNSIGNED NULL,
    power_kw DECIMAL(7,2) NULL,
    engine_code VARCHAR(100) NULL,
    color VARCHAR(50) NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_vehicles_registration_plate (registration_plate),
    UNIQUE KEY uq_vehicles_vin (vin),
    KEY idx_vehicles_make_model (make, model)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vehicle_owners (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id BIGINT UNSIGNED NOT NULL,
    client_id BIGINT UNSIGNED NOT NULL,
    starts_on DATE NOT NULL,
    ends_on DATE NULL,
    notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_vehicle_owners_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles (id),
    CONSTRAINT fk_vehicle_owners_client FOREIGN KEY (client_id) REFERENCES clients (id),
    KEY idx_vehicle_owners_vehicle_dates (vehicle_id, starts_on, ends_on),
    KEY idx_vehicle_owners_client (client_id),
    CONSTRAINT chk_vehicle_owners_dates CHECK (ends_on IS NULL OR ends_on >= starts_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointment_statuses (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL,
    name VARCHAR(100) NOT NULL,
    is_conflict_blocking TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_appointment_statuses_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id BIGINT UNSIGNED NOT NULL,
    vehicle_id BIGINT UNSIGNED NOT NULL,
    status_id TINYINT UNSIGNED NOT NULL,
    scheduled_at DATETIME NOT NULL,
    expected_duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    reason VARCHAR(500) NOT NULL,
    notes TEXT NULL,
    created_by_user_id BIGINT UNSIGNED NOT NULL,
    updated_by_user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_appointments_client FOREIGN KEY (client_id) REFERENCES clients (id),
    CONSTRAINT fk_appointments_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles (id),
    CONSTRAINT fk_appointments_status FOREIGN KEY (status_id) REFERENCES appointment_statuses (id),
    CONSTRAINT fk_appointments_created_by FOREIGN KEY (created_by_user_id) REFERENCES users (id),
    CONSTRAINT fk_appointments_updated_by FOREIGN KEY (updated_by_user_id) REFERENCES users (id),
    KEY idx_appointments_vehicle_scheduled (vehicle_id, scheduled_at),
    KEY idx_appointments_schedule_conflicts (scheduled_at, status_id),
    KEY idx_appointments_client_scheduled (client_id, scheduled_at),
    CONSTRAINT chk_appointments_duration CHECK (expected_duration_minutes > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointment_reminders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    appointment_id BIGINT UNSIGNED NOT NULL,
    remind_at DATETIME NOT NULL,
    channel VARCHAR(30) NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'pending',
    sent_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_appointment_reminders_appointment FOREIGN KEY (appointment_id) REFERENCES appointments (id),
    KEY idx_appointment_reminders_pending (status, remind_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE work_order_statuses (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL,
    name VARCHAR(100) NOT NULL,
    display_order TINYINT UNSIGNED NOT NULL,
    is_terminal TINYINT(1) NOT NULL DEFAULT 0,
    UNIQUE KEY uq_work_order_statuses_code (code),
    UNIQUE KEY uq_work_order_statuses_display_order (display_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE work_order_status_transitions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    from_status_id TINYINT UNSIGNED NOT NULL,
    to_status_id TINYINT UNSIGNED NOT NULL,
    requires_confirmation TINYINT(1) NOT NULL DEFAULT 0,
    required_action_code VARCHAR(100) NULL,
    CONSTRAINT fk_work_order_transitions_from FOREIGN KEY (from_status_id) REFERENCES work_order_statuses (id),
    CONSTRAINT fk_work_order_transitions_to FOREIGN KEY (to_status_id) REFERENCES work_order_statuses (id),
    UNIQUE KEY uq_work_order_status_transition (from_status_id, to_status_id),
    CONSTRAINT chk_work_order_status_transition CHECK (from_status_id <> to_status_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE work_orders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_number VARCHAR(30) NOT NULL,
    appointment_id BIGINT UNSIGNED NULL,
    vehicle_id BIGINT UNSIGNED NOT NULL,
    client_id BIGINT UNSIGNED NOT NULL,
    assigned_user_id BIGINT UNSIGNED NULL,
    status_id TINYINT UNSIGNED NOT NULL,
    received_at DATETIME NOT NULL,
    diagnosis_started_at DATETIME NULL,
    completed_at DATETIME NULL,
    delivered_at DATETIME NULL,
    entry_mileage INT UNSIGNED NULL,
    customer_reason TEXT NOT NULL,
    diagnosis TEXT NULL,
    notes TEXT NULL,
    created_by_user_id BIGINT UNSIGNED NOT NULL,
    updated_by_user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_work_orders_number (work_order_number),
    UNIQUE KEY uq_work_orders_appointment (appointment_id),
    CONSTRAINT fk_work_orders_appointment FOREIGN KEY (appointment_id) REFERENCES appointments (id),
    CONSTRAINT fk_work_orders_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles (id),
    CONSTRAINT fk_work_orders_client FOREIGN KEY (client_id) REFERENCES clients (id),
    CONSTRAINT fk_work_orders_assigned_user FOREIGN KEY (assigned_user_id) REFERENCES users (id),
    CONSTRAINT fk_work_orders_status FOREIGN KEY (status_id) REFERENCES work_order_statuses (id),
    CONSTRAINT fk_work_orders_created_by FOREIGN KEY (created_by_user_id) REFERENCES users (id),
    CONSTRAINT fk_work_orders_updated_by FOREIGN KEY (updated_by_user_id) REFERENCES users (id),
    KEY idx_work_orders_status_received (status_id, received_at),
    KEY idx_work_orders_vehicle (vehicle_id),
    KEY idx_work_orders_client (client_id),
    KEY idx_work_orders_assigned_user (assigned_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vehicle_mileage_readings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id BIGINT UNSIGNED NOT NULL,
    mileage INT UNSIGNED NOT NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    recorded_by_user_id BIGINT UNSIGNED NULL,
    source VARCHAR(50) NOT NULL DEFAULT 'manual',
    notes VARCHAR(500) NULL,
    CONSTRAINT fk_mileage_readings_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles (id),
    CONSTRAINT fk_mileage_readings_user FOREIGN KEY (recorded_by_user_id) REFERENCES users (id),
    KEY idx_mileage_readings_vehicle_recorded (vehicle_id, recorded_at),
    KEY idx_mileage_readings_vehicle_mileage (vehicle_id, mileage)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE work_order_tasks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id BIGINT UNSIGNED NOT NULL,
    description VARCHAR(1000) NOT NULL,
    labor_hours DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    hourly_rate DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    labor_amount DECIMAL(14,2) GENERATED ALWAYS AS (labor_hours * hourly_rate) STORED,
    status VARCHAR(30) NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_work_order_tasks_work_order FOREIGN KEY (work_order_id) REFERENCES work_orders (id),
    KEY idx_work_order_tasks_order (work_order_id),
    CONSTRAINT chk_work_order_tasks_hours CHECK (labor_hours >= 0),
    CONSTRAINT chk_work_order_tasks_rate CHECK (hourly_rate >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE suppliers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    tax_id VARCHAR(30) NULL,
    contact_name VARCHAR(150) NULL,
    phone VARCHAR(30) NULL,
    email VARCHAR(255) NULL,
    address VARCHAR(255) NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_suppliers_tax_id (tax_id),
    KEY idx_suppliers_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE parts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    primary_supplier_id BIGINT UNSIGNED NULL,
    name VARCHAR(200) NOT NULL,
    reference_code VARCHAR(100) NOT NULL,
    description TEXT NULL,
    purchase_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    sale_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    current_stock DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    minimum_stock DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_parts_primary_supplier FOREIGN KEY (primary_supplier_id) REFERENCES suppliers (id),
    UNIQUE KEY uq_parts_reference_code (reference_code),
    KEY idx_parts_name (name),
    KEY idx_parts_stock (current_stock, minimum_stock),
    CONSTRAINT chk_parts_stock CHECK (current_stock >= 0),
    CONSTRAINT chk_parts_minimum_stock CHECK (minimum_stock >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_order_statuses (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL,
    name VARCHAR(100) NOT NULL,
    UNIQUE KEY uq_purchase_order_statuses_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_orders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    supplier_id BIGINT UNSIGNED NOT NULL,
    status_id TINYINT UNSIGNED NOT NULL,
    ordered_at DATETIME NOT NULL,
    expected_arrival_on DATE NULL,
    received_at DATETIME NULL,
    notes TEXT NULL,
    created_by_user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_purchase_orders_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id),
    CONSTRAINT fk_purchase_orders_status FOREIGN KEY (status_id) REFERENCES purchase_order_statuses (id),
    CONSTRAINT fk_purchase_orders_created_by FOREIGN KEY (created_by_user_id) REFERENCES users (id),
    KEY idx_purchase_orders_supplier_status (supplier_id, status_id),
    KEY idx_purchase_orders_expected_arrival (expected_arrival_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_order_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    purchase_order_id BIGINT UNSIGNED NOT NULL,
    part_id BIGINT UNSIGNED NOT NULL,
    quantity DECIMAL(12,3) NOT NULL,
    unit_purchase_price DECIMAL(12,2) NOT NULL,
    received_quantity DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    CONSTRAINT fk_purchase_order_items_order FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id),
    CONSTRAINT fk_purchase_order_items_part FOREIGN KEY (part_id) REFERENCES parts (id),
    UNIQUE KEY uq_purchase_order_item_part (purchase_order_id, part_id),
    UNIQUE KEY uq_purchase_order_items_id_order_part (id, purchase_order_id, part_id),
    CONSTRAINT chk_purchase_order_items_quantity CHECK (quantity > 0),
    CONSTRAINT chk_purchase_order_items_received CHECK (received_quantity >= 0 AND received_quantity <= quantity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE work_order_parts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id BIGINT UNSIGNED NOT NULL,
    work_order_task_id BIGINT UNSIGNED NULL,
    part_id BIGINT UNSIGNED NOT NULL,
    description VARCHAR(500) NOT NULL,
    quantity DECIMAL(12,3) NOT NULL,
    unit_sale_price DECIMAL(12,2) NOT NULL,
    line_amount DECIMAL(14,2) GENERATED ALWAYS AS (quantity * unit_sale_price) STORED,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_work_order_parts_order FOREIGN KEY (work_order_id) REFERENCES work_orders (id),
    CONSTRAINT fk_work_order_parts_task FOREIGN KEY (work_order_task_id) REFERENCES work_order_tasks (id),
    CONSTRAINT fk_work_order_parts_part FOREIGN KEY (part_id) REFERENCES parts (id),
    UNIQUE KEY uq_work_order_parts_id_part_order (id, part_id, work_order_id),
    KEY idx_work_order_parts_order (work_order_id),
    KEY idx_work_order_parts_part (part_id),
    CONSTRAINT chk_work_order_parts_quantity CHECK (quantity > 0),
    CONSTRAINT chk_work_order_parts_price CHECK (unit_sale_price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_movement_types (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL,
    name VARCHAR(100) NOT NULL,
    UNIQUE KEY uq_inventory_movement_types_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_movements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    part_id BIGINT UNSIGNED NOT NULL,
    movement_type_id TINYINT UNSIGNED NOT NULL,
    quantity DECIMAL(12,3) NOT NULL,
    previous_stock DECIMAL(12,3) NOT NULL,
    resulting_stock DECIMAL(12,3) NOT NULL,
    work_order_id BIGINT UNSIGNED NULL,
    work_order_part_id BIGINT UNSIGNED NULL,
    purchase_order_id BIGINT UNSIGNED NULL,
    purchase_order_item_id BIGINT UNSIGNED NULL,
    performed_by_user_id BIGINT UNSIGNED NOT NULL,
    occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reason VARCHAR(255) NULL,
    notes TEXT NULL,
    CONSTRAINT fk_inventory_movements_part FOREIGN KEY (part_id) REFERENCES parts (id),
    CONSTRAINT fk_inventory_movements_type FOREIGN KEY (movement_type_id) REFERENCES inventory_movement_types (id),
    CONSTRAINT fk_inventory_movements_work_order FOREIGN KEY (work_order_id) REFERENCES work_orders (id),
    CONSTRAINT fk_inventory_movements_work_order_part
        FOREIGN KEY (work_order_part_id, part_id, work_order_id)
        REFERENCES work_order_parts (id, part_id, work_order_id),
    CONSTRAINT fk_inventory_movements_purchase_order FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id),
    CONSTRAINT fk_inventory_movements_purchase_order_item
        FOREIGN KEY (purchase_order_item_id, purchase_order_id, part_id)
        REFERENCES purchase_order_items (id, purchase_order_id, part_id),
    CONSTRAINT fk_inventory_movements_user FOREIGN KEY (performed_by_user_id) REFERENCES users (id),
    KEY idx_inventory_movements_part_occurred (part_id, occurred_at),
    KEY idx_inventory_movements_work_order (work_order_id, occurred_at),
    KEY idx_inventory_movements_purchase_order (purchase_order_id, occurred_at),
    KEY idx_inventory_movements_type_occurred (movement_type_id, occurred_at),
    CONSTRAINT chk_inventory_movements_quantity CHECK (quantity <> 0),
    CONSTRAINT chk_inventory_movements_stocks CHECK (previous_stock >= 0 AND resulting_stock >= 0),
    CONSTRAINT chk_inventory_movements_result CHECK (resulting_stock = previous_stock + quantity),
    CONSTRAINT chk_inventory_movements_work_order_part CHECK (
        work_order_part_id IS NULL OR work_order_id IS NOT NULL
    ),
    CONSTRAINT chk_inventory_movements_purchase_order_item CHECK (
        purchase_order_item_id IS NULL OR purchase_order_id IS NOT NULL
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quote_statuses (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL,
    name VARCHAR(100) NOT NULL,
    UNIQUE KEY uq_quote_statuses_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quotes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id BIGINT UNSIGNED NOT NULL,
    version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    status_id TINYINT UNSIGNED NOT NULL,
    issued_at DATETIME NULL,
    valid_until DATE NULL,
    subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    vat_rate DECIMAL(5,2) NOT NULL DEFAULT 21.00,
    vat_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    notes TEXT NULL,
    created_by_user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_quotes_work_order FOREIGN KEY (work_order_id) REFERENCES work_orders (id),
    CONSTRAINT fk_quotes_status FOREIGN KEY (status_id) REFERENCES quote_statuses (id),
    CONSTRAINT fk_quotes_created_by FOREIGN KEY (created_by_user_id) REFERENCES users (id),
    UNIQUE KEY uq_quotes_work_order_version (work_order_id, version),
    KEY idx_quotes_status (status_id),
    CONSTRAINT chk_quotes_vat_rate CHECK (vat_rate >= 0),
    CONSTRAINT chk_quotes_amounts CHECK (subtotal >= 0 AND vat_amount >= 0 AND total >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quote_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id BIGINT UNSIGNED NOT NULL,
    item_type VARCHAR(30) NOT NULL,
    description VARCHAR(1000) NOT NULL,
    quantity DECIMAL(12,3) NOT NULL DEFAULT 1.000,
    unit_amount DECIMAL(12,2) NOT NULL,
    line_amount DECIMAL(14,2) GENERATED ALWAYS AS (quantity * unit_amount) STORED,
    source_work_order_task_id BIGINT UNSIGNED NULL,
    source_work_order_part_id BIGINT UNSIGNED NULL,
    CONSTRAINT fk_quote_items_quote FOREIGN KEY (quote_id) REFERENCES quotes (id),
    CONSTRAINT fk_quote_items_task FOREIGN KEY (source_work_order_task_id) REFERENCES work_order_tasks (id),
    CONSTRAINT fk_quote_items_part FOREIGN KEY (source_work_order_part_id) REFERENCES work_order_parts (id),
    KEY idx_quote_items_quote (quote_id),
    CONSTRAINT chk_quote_items_quantity CHECK (quantity > 0),
    CONSTRAINT chk_quote_items_unit_amount CHECK (unit_amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoice_statuses (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL,
    name VARCHAR(100) NOT NULL,
    UNIQUE KEY uq_invoice_statuses_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_number VARCHAR(30) NOT NULL,
    work_order_id BIGINT UNSIGNED NULL,
    quote_id BIGINT UNSIGNED NULL,
    client_id BIGINT UNSIGNED NOT NULL,
    status_id TINYINT UNSIGNED NOT NULL,
    issued_on DATE NOT NULL,
    subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    vat_rate DECIMAL(5,2) NOT NULL DEFAULT 21.00,
    vat_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    notes TEXT NULL,
    created_by_user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_invoices_number (invoice_number),
    CONSTRAINT fk_invoices_work_order FOREIGN KEY (work_order_id) REFERENCES work_orders (id),
    CONSTRAINT fk_invoices_quote FOREIGN KEY (quote_id) REFERENCES quotes (id),
    CONSTRAINT fk_invoices_client FOREIGN KEY (client_id) REFERENCES clients (id),
    CONSTRAINT fk_invoices_status FOREIGN KEY (status_id) REFERENCES invoice_statuses (id),
    CONSTRAINT fk_invoices_created_by FOREIGN KEY (created_by_user_id) REFERENCES users (id),
    KEY idx_invoices_work_order (work_order_id),
    KEY idx_invoices_client_issued (client_id, issued_on),
    KEY idx_invoices_status (status_id),
    CONSTRAINT chk_invoices_vat_rate CHECK (vat_rate >= 0),
    CONSTRAINT chk_invoices_amounts CHECK (subtotal >= 0 AND vat_amount >= 0 AND total >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoice_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    item_type VARCHAR(30) NOT NULL,
    description VARCHAR(1000) NOT NULL,
    quantity DECIMAL(12,3) NOT NULL DEFAULT 1.000,
    unit_amount DECIMAL(12,2) NOT NULL,
    line_amount DECIMAL(14,2) GENERATED ALWAYS AS (quantity * unit_amount) STORED,
    CONSTRAINT fk_invoice_items_invoice FOREIGN KEY (invoice_id) REFERENCES invoices (id),
    KEY idx_invoice_items_invoice (invoice_id),
    CONSTRAINT chk_invoice_items_quantity CHECK (quantity > 0),
    CONSTRAINT chk_invoice_items_unit_amount CHECK (unit_amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(14,2) NOT NULL,
    paid_at DATETIME NOT NULL,
    payment_method VARCHAR(50) NOT NULL,
    reference VARCHAR(150) NULL,
    notes TEXT NULL,
    registered_by_user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_payments_invoice FOREIGN KEY (invoice_id) REFERENCES invoices (id),
    CONSTRAINT fk_payments_registered_by FOREIGN KEY (registered_by_user_id) REFERENCES users (id),
    KEY idx_payments_invoice_paid_at (invoice_id, paid_at),
    CONSTRAINT chk_payments_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attachments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id BIGINT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    file_size_bytes BIGINT UNSIGNED NOT NULL,
    storage_key VARCHAR(500) NOT NULL,
    uploaded_by_user_id BIGINT UNSIGNED NOT NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_attachments_work_order FOREIGN KEY (work_order_id) REFERENCES work_orders (id),
    CONSTRAINT fk_attachments_uploaded_by FOREIGN KEY (uploaded_by_user_id) REFERENCES users (id),
    UNIQUE KEY uq_attachments_storage_key (storage_key),
    KEY idx_attachments_work_order_uploaded (work_order_id, uploaded_at),
    CONSTRAINT chk_attachments_size CHECK (file_size_bytes > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE maintenance_types (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL,
    name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    default_interval_km INT UNSIGNED NULL,
    default_interval_months SMALLINT UNSIGNED NULL,
    UNIQUE KEY uq_maintenance_types_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vehicle_maintenances (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id BIGINT UNSIGNED NOT NULL,
    maintenance_type_id BIGINT UNSIGNED NOT NULL,
    work_order_id BIGINT UNSIGNED NULL,
    performed_on DATE NOT NULL,
    mileage INT UNSIGNED NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_vehicle_maintenances_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles (id),
    CONSTRAINT fk_vehicle_maintenances_type FOREIGN KEY (maintenance_type_id) REFERENCES maintenance_types (id),
    CONSTRAINT fk_vehicle_maintenances_work_order FOREIGN KEY (work_order_id) REFERENCES work_orders (id),
    KEY idx_vehicle_maintenances_due_basis (vehicle_id, maintenance_type_id, performed_on),
    KEY idx_vehicle_maintenances_work_order (work_order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vehicle_maintenance_plans (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id BIGINT UNSIGNED NOT NULL,
    maintenance_type_id BIGINT UNSIGNED NOT NULL,
    interval_km INT UNSIGNED NULL,
    interval_months SMALLINT UNSIGNED NULL,
    next_due_mileage INT UNSIGNED NULL,
    next_due_on DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_maintenance_plans_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles (id),
    CONSTRAINT fk_maintenance_plans_type FOREIGN KEY (maintenance_type_id) REFERENCES maintenance_types (id),
    UNIQUE KEY uq_vehicle_maintenance_plan (vehicle_id, maintenance_type_id),
    KEY idx_maintenance_plans_due_date (is_active, next_due_on),
    KEY idx_maintenance_plans_due_mileage (is_active, next_due_mileage)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(100) NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    details JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_activity_log_user FOREIGN KEY (user_id) REFERENCES users (id),
    KEY idx_activity_log_entity (entity_type, entity_id, created_at),
    KEY idx_activity_log_user_created (user_id, created_at),
    KEY idx_activity_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Initial reference data. The application will later create the administrator user.
INSERT INTO roles (code, name, description) VALUES
    ('administrator', 'Administrador', 'Acceso completo al sistema');

INSERT INTO appointment_statuses (code, name, is_conflict_blocking) VALUES
    ('pending', 'Pendiente', 1),
    ('confirmed', 'Confirmada', 1),
    ('arrived', 'Cliente ha llegado', 1),
    ('no_show', 'No presentado', 0),
    ('cancelled', 'Cancelada', 0);

INSERT INTO work_order_statuses (code, name, display_order, is_terminal) VALUES
    ('received', 'Recibido', 10, 0),
    ('diagnosis', 'Diagnóstico', 20, 0),
    ('quotation', 'Presupuesto', 30, 0),
    ('awaiting_approval', 'Esperando aprobación', 40, 0),
    ('awaiting_parts', 'Esperando piezas', 50, 0),
    ('in_repair', 'En reparación', 60, 0),
    ('testing', 'Pruebas', 70, 0),
    ('finished', 'Terminado', 80, 0),
    ('delivered', 'Entregado', 90, 1),
    ('cancelled', 'Cancelado', 100, 1);

-- Initial permitted flow. The service layer can require the indicated action
-- before applying transitions that affect approval or vehicle handover.
INSERT INTO work_order_status_transitions
    (from_status_id, to_status_id, requires_confirmation, required_action_code)
SELECT source.id, target.id, flow.requires_confirmation, flow.required_action_code
FROM (
    SELECT 'received' AS from_code, 'diagnosis' AS to_code, 0 AS requires_confirmation, NULL AS required_action_code
    UNION ALL SELECT 'diagnosis', 'quotation', 0, NULL
    UNION ALL SELECT 'quotation', 'awaiting_approval', 0, NULL
    UNION ALL SELECT 'awaiting_approval', 'quotation', 0, NULL
    UNION ALL SELECT 'awaiting_approval', 'in_repair', 1, 'customer_approval'
    UNION ALL SELECT 'awaiting_approval', 'awaiting_parts', 1, 'customer_approval'
    UNION ALL SELECT 'awaiting_parts', 'in_repair', 0, NULL
    UNION ALL SELECT 'in_repair', 'testing', 0, NULL
    UNION ALL SELECT 'testing', 'finished', 0, NULL
    UNION ALL SELECT 'finished', 'delivered', 1, 'vehicle_handover'
    UNION ALL SELECT 'received', 'cancelled', 1, 'cancellation_reason'
    UNION ALL SELECT 'diagnosis', 'cancelled', 1, 'cancellation_reason'
    UNION ALL SELECT 'quotation', 'cancelled', 1, 'cancellation_reason'
    UNION ALL SELECT 'awaiting_approval', 'cancelled', 1, 'cancellation_reason'
    UNION ALL SELECT 'awaiting_parts', 'cancelled', 1, 'cancellation_reason'
    UNION ALL SELECT 'in_repair', 'cancelled', 1, 'cancellation_reason'
    UNION ALL SELECT 'testing', 'cancelled', 1, 'cancellation_reason'
    UNION ALL SELECT 'finished', 'cancelled', 1, 'cancellation_reason'
) AS flow
JOIN work_order_statuses AS source ON source.code = flow.from_code
JOIN work_order_statuses AS target ON target.code = flow.to_code;

INSERT INTO purchase_order_statuses (code, name) VALUES
    ('draft', 'Borrador'), ('ordered', 'Pedido'), ('partial', 'Recibido parcialmente'),
    ('received', 'Recibido'), ('cancelled', 'Cancelado');

INSERT INTO inventory_movement_types (code, name) VALUES
    ('purchase_receipt', 'Recepción de compra'),
    ('work_order_consumption', 'Consumo en orden de trabajo'),
    ('manual_adjustment', 'Ajuste manual'),
    ('return', 'Devolución'),
    ('correction', 'Corrección');

INSERT INTO quote_statuses (code, name) VALUES
    ('draft', 'Borrador'), ('sent', 'Enviado'), ('accepted', 'Aceptado'), ('rejected', 'Rechazado');

INSERT INTO invoice_statuses (code, name) VALUES
    ('pending', 'Pendiente'), ('partial_payment', 'Pago parcial'), ('paid', 'Pagado');
