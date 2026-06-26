-- PRAN platform schema for static HTML + PHP + MySQL shared hosting.
-- Additive to the existing production `ngos` table unless noted.

-- Existing production ngos table additions required by VA-1/VA-5/VA-9.
-- Run these once after confirming the columns are not already present.
ALTER TABLE ngos ADD COLUMN user_id INT NULL;
ALTER TABLE ngos ADD COLUMN kyc_status ENUM('PENDING','UNDER_REVIEW','APPROVED','REJECTED') DEFAULT 'PENDING';
ALTER TABLE ngos ADD COLUMN kyc_reviewed_by INT NULL;
ALTER TABLE ngos ADD COLUMN kyc_reviewed_at TIMESTAMP NULL;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(255) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  display_name VARCHAR(255) NULL,
  entity_type ENUM('NGO','CORPORATE_BUYER','COMMUNITY','INSTITUTE','MUNICIPAL','COMPLIANCE_ENTITY','ADMIN') NOT NULL,
  entity_ref_id INT NULL,
  status ENUM('ACTIVE','SUSPENDED') DEFAULT 'ACTIVE',
  ledger_id VARCHAR(30) UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS corporate_buyers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  company_name VARCHAR(255) NOT NULL,
  company_type VARCHAR(60),
  industry_sector VARCHAR(100),
  incorporation_year INT,
  website VARCHAR(255),
  registered_address TEXT,
  country VARCHAR(100) DEFAULT 'India',
  city VARCHAR(100),
  state VARCHAR(100),
  corporate_email VARCHAR(255),
  contact_number VARCHAR(20),
  contact_full_name VARCHAR(255),
  contact_designation VARCHAR(150),
  contact_email VARCHAR(255),
  contact_number_person VARCHAR(20),
  linkedin_profile VARCHAR(255),
  authorized_person_id_proof VARCHAR(500),
  purchase_purpose ENUM('NEUTRALITY','NETZERO','VOLUNTARY','COMPLIANCE'),
  expected_quantity INT,
  preferred_credit_categories TEXT,
  has_existing_suppliers BOOLEAN DEFAULT FALSE,
  preferred_geography VARCHAR(255),
  purchase_frequency VARCHAR(60),
  est_annual_budget_usd DECIMAL(15,2),
  cin VARCHAR(21),
  gstin VARCHAR(15),
  kyc_status ENUM('PENDING','UNDER_REVIEW','APPROVED','REJECTED') DEFAULT 'PENDING',
  kyc_reviewed_by INT NULL,
  kyc_reviewed_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_corporate_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS communities (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  community_name VARCHAR(255) NOT NULL,
  community_type VARCHAR(100),
  year_established INT,
  legal_status VARCHAR(100),
  contact_name VARCHAR(255),
  contact_designation VARCHAR(150),
  contact_number VARCHAR(20),
  contact_email VARCHAR(255),
  gender VARCHAR(50),
  age_group VARCHAR(50),
  role VARCHAR(100),
  years_experience INT,
  auth_person_id_proof VARCHAR(500),
  short_bio TEXT,
  address TEXT,
  city_village VARCHAR(150),
  district VARCHAR(150),
  state VARCHAR(100),
  pincode VARCHAR(10),
  nearest_natural_feature VARCHAR(255),
  google_map_link VARCHAR(500),
  main_areas_of_work TEXT,
  total_projects INT,
  area_covered VARCHAR(100),
  co2_reduction_estimate VARCHAR(100),
  kyc_status ENUM('PENDING','UNDER_REVIEW','APPROVED','REJECTED') DEFAULT 'PENDING',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_communities_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS institutes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  entity_type VARCHAR(100),
  official_name VARCHAR(255),
  short_name VARCHAR(100),
  establishment_date DATE,
  institute_code VARCHAR(100),
  website_url VARCHAR(255),
  registered_address TEXT,
  state VARCHAR(100),
  district VARCHAR(150),
  city_town VARCHAR(150),
  pincode VARCHAR(10),
  official_email VARCHAR(255),
  office_phone VARCHAR(20),
  contact_full_name VARCHAR(255),
  contact_designation VARCHAR(150),
  contact_email VARCHAR(255),
  contact_mobile VARCHAR(20),
  board_affiliation VARCHAR(150),
  udise_code VARCHAR(50),
  school_level VARCHAR(100),
  management_type VARCHAR(100),
  total_students INT,
  total_teachers INT,
  affiliated_university VARCHAR(255),
  approval_body VARCHAR(255),
  kyc_status ENUM('PENDING','UNDER_REVIEW','APPROVED','REJECTED') DEFAULT 'PENDING',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_institutes_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS municipal_bodies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  local_body_type VARCHAR(100),
  official_name VARCHAR(255),
  ulb_rural_code VARCHAR(100),
  establishment_date DATE,
  state VARCHAR(100),
  district VARCHAR(150),
  block_tehsil VARCHAR(150),
  city_village VARCHAR(150),
  pincode VARCHAR(10),
  website VARCHAR(255),
  registered_address TEXT,
  official_email VARCHAR(255),
  office_contact VARCHAR(20),
  officer_name VARCHAR(255),
  officer_designation VARCHAR(150),
  officer_email VARCHAR(255),
  officer_mobile VARCHAR(20),
  officer_id_type VARCHAR(60),
  officer_id_number VARCHAR(100),
  officer_id_proof VARCHAR(500),
  population_served INT,
  total_wards_villages INT,
  total_area_sqkm DECIMAL(10,2),
  administrative_zone VARCHAR(150),
  govt_notification VARCHAR(500),
  kyc_status ENUM('PENDING','UNDER_REVIEW','APPROVED','REJECTED') DEFAULT 'PENDING',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_municipal_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS projects (
  id INT AUTO_INCREMENT PRIMARY KEY,
  seller_user_id INT NOT NULL,
  seller_entity_type ENUM('NGO','CORPORATE_BUYER','COMMUNITY','INSTITUTE','MUNICIPAL') NOT NULL,
  protocol_type ENUM('SOLAR','TREE','BIOCHAR','WASTE','OTHER') NOT NULL,
  name VARCHAR(255) NOT NULL,
  slug VARCHAR(255) UNIQUE,
  short_description VARCHAR(500),
  full_description TEXT,
  location_state VARCHAR(100),
  location_district VARCHAR(150),
  estimated_tco2e_per_year DECIMAL(12,2),
  estimated_credits INT,
  protocol_data JSON,
  cover_image_path VARCHAR(500),
  status ENUM('DRAFT','SUBMITTED','UNDER_REVIEW','APPROVED','REJECTED','DELISTED') DEFAULT 'DRAFT',
  rejection_reason TEXT,
  reviewed_by INT NULL,
  reviewed_at TIMESTAMP NULL,
  price_per_credit_inr DECIMAL(10,2),
  volume_available INT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_projects_status (status),
  INDEX idx_projects_seller (seller_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS buy_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  request_reference VARCHAR(30) UNIQUE NOT NULL,
  buyer_user_id INT NOT NULL,
  project_id INT NOT NULL,
  requested_volume INT NOT NULL,
  purchase_purpose VARCHAR(60),
  reporting_year VARCHAR(7),
  additional_notes TEXT,
  status ENUM('RECEIVED','TEAM_REVIEWING','CONNECTING_PARTIES','QUOTE_SHARED','BUYER_CONFIRMED','COMPLETED','DECLINED','CANCELLED') DEFAULT 'RECEIVED',
  internal_notes TEXT,
  assigned_to VARCHAR(255),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_buy_requests_buyer (buyer_user_id),
  INDEX idx_buy_requests_project (project_id),
  INDEX idx_buy_requests_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS compliance_entities (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  legal_name VARCHAR(255) NOT NULL,
  cin VARCHAR(21),
  pan VARCHAR(10) NOT NULL,
  gstin VARCHAR(15),
  bee_entity_id VARCHAR(50),
  ccts_sector ENUM('ALUMINIUM','CEMENT','CHLOR_ALKALI','FERTILISER','IRON_STEEL','OIL_REFINERY','PETROCHEMICALS','PULP_PAPER','TEXTILES','OTHER'),
  is_ccts_obligated BOOLEAN DEFAULT FALSE,
  annual_production_capacity TEXT,
  contact_person_name VARCHAR(255),
  contact_person_designation VARCHAR(100),
  contact_email VARCHAR(255),
  contact_phone VARCHAR(15),
  plant_state VARCHAR(100),
  plant_district VARCHAR(150),
  registered_address TEXT,
  kyc_status ENUM('PENDING','UNDER_REVIEW','APPROVED','REJECTED') DEFAULT 'PENDING',
  kyc_reviewed_by INT NULL,
  kyc_reviewed_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_compliance_entities_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS compliance_documents (
  id INT AUTO_INCREMENT PRIMARY KEY,
  entity_id INT NOT NULL,
  document_type ENUM('PAN_CARD','GST_CERTIFICATE','INCORPORATION_CERT','AUTHORISED_SIGNATORY_ID','BOARD_RESOLUTION','BRSR_REPORT','ESG_REPORT','EMISSIONS_DATA','ENERGY_AUDIT_REPORT','PRIOR_CCTS_FILING','OTHER') NOT NULL,
  file_name VARCHAR(255),
  file_path VARCHAR(500) NOT NULL,
  uploaded_by INT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_compliance_documents_entity (entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS compliance_service_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  entity_id INT NOT NULL,
  services_requested SET('ESG_REPORTING','BRSR_REPORTING','CBAM_ALIGNMENT','OTHER') NOT NULL,
  other_service_notes TEXT,
  reporting_year VARCHAR(7),
  urgency ENUM('HIGH','NORMAL','LOW') DEFAULT 'NORMAL',
  notes TEXT,
  status ENUM('RECEIVED','IN_PROGRESS','COMPLETED','DECLINED') DEFAULT 'RECEIVED',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_compliance_service_entity (entity_id),
  INDEX idx_compliance_service_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS compliance_assessments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  entity_id INT NOT NULL,
  result ENUM('SURPLUS','DEFICIT','BALANCED') NOT NULL,
  amount_cccs INT NOT NULL,
  methodology_notes TEXT,
  reporting_year VARCHAR(7),
  calculated_by INT NOT NULL,
  calculated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  pdf_summary_path VARCHAR(500),
  INDEX idx_compliance_assessments_entity (entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS compliance_trade_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  request_reference VARCHAR(30) UNIQUE NOT NULL,
  entity_id INT NOT NULL,
  exchange ENUM('IEX','PXIL','HPX') NOT NULL,
  direction ENUM('BUY_TO_COVER_DEFICIT','SELL_SURPLUS') NOT NULL,
  volume_cccs INT NOT NULL,
  deadline DATE,
  status ENUM('RECEIVED','TEAM_REVIEWING','FACILITATING','COMPLETED','DECLINED') DEFAULT 'RECEIVED',
  internal_notes TEXT,
  assigned_to VARCHAR(255),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_compliance_trade_entity (entity_id),
  INDEX idx_compliance_trade_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notification_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  notification_type VARCHAR(60) NOT NULL,
  related_table VARCHAR(60),
  related_id INT,
  sent_to VARCHAR(255),
  sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  success BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
