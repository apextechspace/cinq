CREATE TABLE IF NOT EXISTS cq_users (
 id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL UNIQUE, pass VARCHAR(255) NOT NULL,
 role VARCHAR(20) NOT NULL, active TINYINT DEFAULT 1, version INT DEFAULT 1
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS cq_floors (
 floor VARCHAR(60) PRIMARY KEY, rate INT UNSIGNED NOT NULL, availability VARCHAR(32) NOT NULL DEFAULT 'Enquire'
) ENGINE=InnoDB;
INSERT IGNORE INTO cq_floors(floor,rate) VALUES ('Basement',45000),('Ground floor',50000),('First floor',45000),('Second floor',40000),('Third floor',35000),('Penthouse',45000);
CREATE TABLE IF NOT EXISTS cq_requests (
 id INT AUTO_INCREMENT PRIMARY KEY, ref VARCHAR(24) NOT NULL UNIQUE, fingerprint CHAR(64) NOT NULL UNIQUE,
 created DATETIME NOT NULL, kind VARCHAR(40) NOT NULL, person VARCHAR(200) NOT NULL, business VARCHAR(200) NOT NULL,
 email VARCHAR(200) NOT NULL, phone VARCHAR(35) NOT NULL, unit VARCHAR(200) NOT NULL, floor VARCHAR(60) NOT NULL,
 fit VARCHAR(200) NOT NULL, area DECIMAL(10,2), preferred DATE, consent_at DATETIME NOT NULL,
 status VARCHAR(32) DEFAULT 'New', appointment DATETIME, notes TEXT, revision INT DEFAULT 1,
 INDEX(status), INDEX(appointment), INDEX(email)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS cq_mail (
 id INT AUTO_INCREMENT PRIMARY KEY, request_id INT, recipient VARCHAR(200) NOT NULL, reply_address VARCHAR(200) NOT NULL,
 subject VARCHAR(250) NOT NULL, body TEXT NOT NULL, created DATETIME NOT NULL, sent DATETIME,
 state VARCHAR(16) DEFAULT 'Queued', attempts INT DEFAULT 0, due DATETIME NOT NULL,
 INDEX(state,due), FOREIGN KEY(request_id) REFERENCES cq_requests(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS cq_audit (
 id INT AUTO_INCREMENT PRIMARY KEY, actor VARCHAR(200), event VARCHAR(255), created DATETIME NOT NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS cq_limits (
 bucket CHAR(64) PRIMARY KEY, hits INT NOT NULL, expires INT NOT NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS cq_templates (
 title VARCHAR(100) PRIMARY KEY, body TEXT NOT NULL
) ENGINE=InnoDB;
INSERT IGNORE INTO cq_templates VALUES ('Viewing follow-up','Thank you for visiting CINQ Plaza. Please let us know if you would like to discuss the next steps.'),('Space requirements','Thank you for your interest in CINQ Plaza. Please confirm your preferred floor, total area and intended business use.');

CREATE TABLE IF NOT EXISTS cq_allocations (
 space_key VARCHAR(50) PRIMARY KEY, allocated TINYINT NOT NULL
) ENGINE=InnoDB;
