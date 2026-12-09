-- HireUp database: schema + sample data
-- Import in phpMyAdmin (Import tab) or: mysql -u root < hireup.sql
-- All sample accounts use the test password: HireUp123!
-- Dates are written relative to NOW() / CURDATE(), so the data stays "fresh" whenever it is imported.

DROP DATABASE IF EXISTS hireup;
CREATE DATABASE hireup CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE hireup;

-- users and companies point at each other, so checks are paused while the sample data loads
SET FOREIGN_KEY_CHECKS = 0;

-- Every account: job seekers, company HR members and admins
CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,                -- password_hash(), never the real password
    phone VARCHAR(15),
    role ENUM('seeker', 'hr', 'admin') NOT NULL,
    company_id INT NULL,                           -- only for HR: the company they belong to
    remember_token VARCHAR(64) NULL,               -- random code in the "remember me" cookie
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- A company can have many HR members; the owner manages the team
CREATE TABLE companies (
    company_id INT AUTO_INCREMENT PRIMARY KEY,
    owner_id INT NULL,
    name VARCHAR(100) NOT NULL,
    industry VARCHAR(60) NOT NULL,
    city VARCHAR(60) NOT NULL,
    website VARCHAR(150),
    about TEXT,
    join_code CHAR(8) NOT NULL UNIQUE,             -- other HR members join with this code
    is_verified TINYINT(1) NOT NULL DEFAULT 0,     -- jobs stay hidden until an admin verifies
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

ALTER TABLE users ADD FOREIGN KEY (company_id) REFERENCES companies(company_id) ON DELETE SET NULL;

-- One profile per job seeker: the "CV as text"
CREATE TABLE seeker_profiles (
    user_id INT PRIMARY KEY,
    headline VARCHAR(100),
    city VARCHAR(60),
    skills VARCHAR(255),                           -- comma separated
    summary TEXT,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE educations (
    education_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    school VARCHAR(100) NOT NULL,
    degree ENUM('SMA/SMK', 'D3', 'D4', 'S1', 'S2') NOT NULL,
    major VARCHAR(100) NOT NULL,
    gpa DECIMAL(3,2) NULL,
    start_year SMALLINT NOT NULL,
    end_year SMALLINT NULL,                        -- NULL = still studying
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Work AND non-work experience: organizations, projects and volunteering count for fresh graduates
CREATE TABLE experiences (
    experience_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(100) NOT NULL,
    organization VARCHAR(100) NOT NULL,
    type ENUM('job', 'internship', 'organization', 'project', 'volunteer') NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NULL,                            -- NULL = ongoing
    description TEXT,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE certificates (
    certificate_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(100) NOT NULL,
    issuer VARCHAR(100) NOT NULL,
    issued_date DATE NOT NULL,
    file_name VARCHAR(100) NOT NULL,               -- random name inside uploads/certificates
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE categories (
    category_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE jobs (
    job_id INT AUTO_INCREMENT PRIMARY KEY,
    company_id INT NOT NULL,
    category_id INT NOT NULL,
    posted_by INT NULL,                            -- the HR member who created it
    title VARCHAR(100) NOT NULL,
    description TEXT NOT NULL,
    requirements TEXT NOT NULL,                    -- one requirement per line
    job_type ENUM('Full-time', 'Part-time', 'Contract', 'Internship', 'Freelance') NOT NULL,
    work_mode ENUM('Onsite', 'Hybrid', 'Remote') NOT NULL,
    city VARCHAR(60) NOT NULL,
    salary_min INT NOT NULL,                       -- monthly, in rupiah; required (pay transparency)
    salary_max INT NOT NULL,
    is_fresh_grad TINYINT(1) NOT NULL DEFAULT 0,
    is_disability_friendly TINYINT(1) NOT NULL DEFAULT 0,
    accommodation_note VARCHAR(255) NULL,
    has_bpjs TINYINT(1) NOT NULL DEFAULT 0,
    deadline DATE NOT NULL,                        -- after this date the job hides itself
    status ENUM('open', 'closed', 'removed') NOT NULL DEFAULT 'open',  -- removed = taken down by an admin
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(company_id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(category_id) ON DELETE RESTRICT,
    FOREIGN KEY (posted_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- One application per seeker per job
CREATE TABLE applications (
    application_id INT AUTO_INCREMENT PRIMARY KEY,
    job_id INT NOT NULL,
    user_id INT NOT NULL,
    cover_note TEXT NULL,
    status ENUM('Submitted', 'Reviewed', 'Interview', 'Accepted', 'Rejected') NOT NULL DEFAULT 'Submitted',
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    responded_at DATETIME NULL,                    -- first time HR changed the status; used for the response rate
    UNIQUE (job_id, user_id),
    FOREIGN KEY (job_id) REFERENCES jobs(job_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Every status change, with who made it: the timeline and the source of the response rate
CREATE TABLE application_logs (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    application_id INT NOT NULL,
    status ENUM('Submitted', 'Reviewed', 'Interview', 'Accepted', 'Rejected') NOT NULL,
    note VARCHAR(255) NULL,
    changed_by INT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (application_id) REFERENCES applications(application_id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE saved_jobs (
    user_id INT NOT NULL,
    job_id INT NOT NULL,
    saved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, job_id),
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (job_id) REFERENCES jobs(job_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- One saved preference per seeker feeds "Jobs for you"; an empty field means "any"
CREATE TABLE preferences (
    user_id INT PRIMARY KEY,
    category_id INT NULL,
    job_type ENUM('Full-time', 'Part-time', 'Contract', 'Internship', 'Freelance') NULL,
    work_mode ENUM('Onsite', 'Hybrid', 'Remote') NULL,
    city VARCHAR(60) NULL,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(category_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE job_reports (
    report_id INT AUTO_INCREMENT PRIMARY KEY,
    job_id INT NOT NULL,
    user_id INT NOT NULL,
    reason ENUM('Asks for money', 'Fake company', 'Discriminatory requirement', 'Misleading salary', 'Other') NOT NULL,
    details TEXT NOT NULL,
    status ENUM('open', 'dismissed', 'actioned') NOT NULL DEFAULT 'open',
    handled_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    handled_at DATETIME NULL,
    FOREIGN KEY (job_id) REFERENCES jobs(job_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (handled_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- Sample data
-- ============================================================

-- Job categories
INSERT INTO `categories` (category_id, name) VALUES
(1, 'Administration & Office'),
(2, 'IT & Software'),
(3, 'Marketing & Sales'),
(4, 'Finance & Accounting'),
(5, 'Customer Service'),
(6, 'Logistics & Supply Chain'),
(7, 'Design & Creative'),
(8, 'Hospitality & F&B'),
(9, 'Education & Training'),
(10, 'Manufacturing & Engineering');

-- Accounts (1 admin, 25 HR members, 40 job seekers)
INSERT INTO `users` (user_id, name, email, password, phone, role, company_id, created_at) VALUES
(1, 'Admin HireUp', 'admin@hireup.test', '$2y$10$ooaHHd7vme/kOPtBOq6T1.p5/syTmvT0NxkdDiuvCUNbC3hCDckBe', '081200000001', 'admin', NULL, NOW() - INTERVAL 90 DAY),
(2, 'Rina Wijaya', 'rina@sinardata.test', '$2y$10$WED/3Az2G0.rhsFnJFjkeufRf.7lsCfp.WFkaWw7kd1xHeKBvuxby', '085017748898', 'hr', 1, NOW() - INTERVAL 78 DAY),
(3, 'Bayu Pratama', 'bayu@sinardata.test', '$2y$10$TjODeY6w/m5th2wX7S0X8ua2NaoQOi.3huiuBUUOn3XdnBM3DWeXm', '088419173397', 'hr', 1, NOW() - INTERVAL 74 DAY),
(4, 'Fajar Nugroho', 'fajar@sinardata.test', '$2y$10$C2Vm2CUCGuGRNBseMBc7e.dTxF0Lm0HNBH2pjZ8vLzWJFSwfxEaCW', '088937795087', 'hr', 1, NOW() - INTERVAL 75 DAY),
(5, 'Hendra Gunawan', 'hendra@majulogistik.test', '$2y$10$Pdcrrvzz3nKidzBnMlUmaeFG4e9.wAHKqJlim.Fy3ibP6buDnULvG', '083955644882', 'hr', 2, NOW() - INTERVAL 76 DAY),
(6, 'Eko Prasetyo', 'eko@majulogistik.test', '$2y$10$2edRmOWGk6MvOn4hka8WZur/zorOKor2kGUuGFIsYZ.HOXU.ssFi6', '084549236928', 'hr', 2, NOW() - INTERVAL 79 DAY),
(7, 'Dewi Anggraini', 'dewi@cahayakreatif.test', '$2y$10$zqyLYqx25s2RXtHRpLYPAeyhS/yhOZwDGYNWMy8YLig6C5XRvZWLm', '082111764759', 'hr', 3, NOW() - INTERVAL 85 DAY),
(8, 'Putri Maharani', 'putri@nusakopi.test', '$2y$10$ixWcwpKrpt8ThPJNct3FFuUyw66RXXuG69bj.q8uyy9oWGZW04w6y', '083965536688', 'hr', 4, NOW() - INTERVAL 76 DAY),
(9, 'Galih Permana', 'galih@nusakopi.test', '$2y$10$FaPzmBQ/xM/H5Yv78EQD6OkIKd3EV60VK/TqnwogZKZc.i5QIyUYy', '089629405963', 'hr', 4, NOW() - INTERVAL 70 DAY),
(10, 'Michael Tanoto', 'michael@arunika.test', '$2y$10$AWqF.1ZWx/.Qihq4JcET4eFE2Ux61Cd8ESxRaVRsgydYGHusV8AIy', '089983374458', 'hr', 5, NOW() - INTERVAL 79 DAY),
(11, 'Stefani Wibisono', 'stefani@arunika.test', '$2y$10$Y1IZrBthdP8X8mINICUrZ.xicl0gj2wZCmfN53c8UPkKcepH2yzki', '085522794727', 'hr', 5, NOW() - INTERVAL 83 DAY),
(12, 'Rudi Siregar', 'rudi@bumihijau.test', '$2y$10$/0SG03JT/VREQBeqLAWC3OT8Mt.vwgmujmMmI0hjESuM.Ga6nnFHG', '083790339415', 'hr', 6, NOW() - INTERVAL 83 DAY),
(13, 'Ayu Kusuma', 'ayu@lentera.test', '$2y$10$MHBagsjomtYLx/9HhF6dDe.V9emgFpFB5EubuwVqD0Ipdn4seDhti', '085059904369', 'hr', 7, NOW() - INTERVAL 78 DAY),
(14, 'Dimas Ardiansyah', 'dimas@lentera.test', '$2y$10$kVBThbWnCagkfzPmmMiAB.nWDqdOCno9tuRwd71GIMucgCBNOyxJ2', '087177363847', 'hr', 7, NOW() - INTERVAL 73 DAY),
(15, 'Lina Marlina', 'lina@samudraretail.test', '$2y$10$j/CyZ9CrO80onVGRpJF6MeiPNZ7URmcEAXZWRbRaeXXkICkUR50NC', '082742898661', 'hr', 8, NOW() - INTERVAL 79 DAY),
(16, 'Yoga Pradipta', 'yoga@samudraretail.test', '$2y$10$0HMOv7psDvxbm9/fftFQq.nn5h63CV9JSoaoGjTAfVQwuverKd3EW', '087284016955', 'hr', 8, NOW() - INTERVAL 72 DAY),
(17, 'Agus Setiawan', 'agus@primamesin.test', '$2y$10$VW/sa8Lt3NYhgcR9PxOFCO0Gnx6oJ7dJUa2sK8bqFgnUsVRFNnYd6', '086634083671', 'hr', 9, NOW() - INTERVAL 77 DAY),
(18, 'Komang Ayu Sari', 'komang@rumahdesain.test', '$2y$10$WG9IUuowFvHPUZb9j4q11.8YJGbajObqWJ06VfHf8i23lYJX351zi', '087224017606', 'hr', 10, NOW() - INTERVAL 70 DAY),
(19, 'Wulan Sari', 'wulan@pangansejahtera.test', '$2y$10$ODE2lL0/UAPmGEYdtai/2e/DzfGx9bMLl1l90rBzO54y8p.qd.1Fe', '084372775858', 'hr', 11, NOW() - INTERVAL 76 DAY),
(20, 'Teddy Kurniawan', 'teddy@pangansejahtera.test', '$2y$10$AHUaQs5FySS/v.LPgNBUWuBA8OHfvlgGqjOQaGNiaCHS9zYtF/blW', '086232238371', 'hr', 11, NOW() - INTERVAL 81 DAY),
(21, 'Robert Hamdani', 'robert@jayasentosa.test', '$2y$10$pPhzUUKOkif7zqlmF2AvqOuSe5vNSDMdhT1Ci17Xfg58hHm0fpjfO', '088037721171', 'hr', 12, NOW() - INTERVAL 84 DAY),
(22, 'Siti Rahmawati', 'siti@jayasentosa.test', '$2y$10$jH/GUVzrJoamdPrgNzifVep3Q0opd4BmPCQLeKWhFFbVCnh5GtS6m', '089272887039', 'hr', 12, NOW() - INTERVAL 72 DAY),
(23, 'Nadia Rahma', 'nadia@karyamuda.test', '$2y$10$ZT0wF85AMxFv2wwMZffUy.RPHntEgKLRS3CPu7d9wqB6sV.iAG7wG', '084436052468', 'hr', 13, NOW() - INTERVAL 70 DAY),
(24, 'Indra Saputra', 'indra@mitralayanan.test', '$2y$10$fPfPSGT3gMWNFHAI681HTOtYjao2o8SD5vKH5YgZD9BapGwD2rp/G', '086898413138', 'hr', 14, NOW() - INTERVAL 85 DAY),
(25, 'Citra Dewanti', 'citra@mitralayanan.test', '$2y$10$RvdTfGxpYZqKOmMyacZTOeWoiOOgLh9BbWl3paL2aYa9ssRlACviO', '084691343915', 'hr', 14, NOW() - INTERVAL 71 DAY),
(26, 'Johan Susanto', 'johan@kilauproperti.test', '$2y$10$twdJdF6qNbM9MO7tbfExyOkP0WjHJuc4kZ9XW2f/y3/m3ZJ9r7UMq', '081134208294', 'hr', 15, NOW() - INTERVAL 70 DAY),
(27, 'Andi Saputra', 'andi@mail.test', '$2y$10$fml/f6babOy1hAm3qqcLoOlC9byF5tfSSs9ft3GTYHYlo0MRoiB22', '081311112222', 'seeker', NULL, NOW() - INTERVAL 40 DAY),
(28, 'Sari Melati', 'sari@mail.test', '$2y$10$DM92ZUKfxMl.KL81Ky1UK.4G3sDFOeVZtQLytAfbtUQZNemqTC5JG', '081322223333', 'seeker', NULL, NOW() - INTERVAL 60 DAY),
(29, 'Kevin Halim', 'kevin@mail.test', '$2y$10$KTJNa.eVompPdFc5rl1Wp.4AEjWB5XThgwnYO69ASvAmi7Yz/FAhq', '081333334444', 'seeker', NULL, NOW() - INTERVAL 1 DAY),
(30, 'Rizky Lestari', 'rizky.lestari@mail.test', '$2y$10$Gv9Fb6kDGMbDlWq77VRs7O.2BvDTztmsK/TURUPlieWvxpbYFm5W2', '087392435664', 'seeker', NULL, NOW() - INTERVAL 69 DAY),
(31, 'Nabila Simanjuntak', 'nabila.simanjuntak@mail.test', '$2y$10$IuXBcuaZCxTLDeCkkMkPfuihWY55rhOtAr/e/nyjNxaJ8VxOMPfQi', '083356507789', 'seeker', NULL, NOW() - INTERVAL 119 DAY),
(32, 'Dimas Halim', 'dimas.halim@mail.test', '$2y$10$zHptEsCS5SVyCqjILHlKyuBIw5G5vBoVpgMYydsrC4Ufhy4KqPDAO', '086522868452', 'seeker', NULL, NOW() - INTERVAL 97 DAY),
(33, 'Aulia Permata', 'aulia.permata@mail.test', '$2y$10$nkJ8CvyKeUzIzPI0nQqRJeqs2x89mTfvR1ePidw.SRkCrLlRQ/9ua', '085673168102', 'seeker', NULL, NOW() - INTERVAL 102 DAY),
(34, 'Bagas Saputra', 'bagas.saputra@mail.test', '$2y$10$3HiTU2lxvrH5bN2ITrdFPuUtfiKvhMCvzs6VjBuFWXFHbRWR/ELYO', '085216426910', 'seeker', NULL, NOW() - INTERVAL 84 DAY),
(35, 'Salsabila Nasution', 'salsabila.nasution@mail.test', '$2y$10$BHEiPLOF.2.sC02ocT6LzOgUPcyH0WFzWyBt1tBfe82Stv6maoQ1W', '086231079621', 'seeker', NULL, NOW() - INTERVAL 86 DAY),
(36, 'Arif Gunadi', 'arif.gunadi@mail.test', '$2y$10$aq2xn9zB92VzIuP9U3VkwuquOHaQNallFfLZZSjbzcAmiscM9JfuK', '089568709166', 'seeker', NULL, NOW() - INTERVAL 114 DAY),
(37, 'Intan Kusnadi', 'intan.kusnadi@mail.test', '$2y$10$KSK6pyu7ITdNbqJb.kArnuFyXDob9E1mJ9F3WpDFyIZ5mSIvmHeYu', '086621344188', 'seeker', NULL, NOW() - INTERVAL 117 DAY),
(38, 'Yusuf Pratiwi', 'yusuf.pratiwi@mail.test', '$2y$10$lOzkFEJLAY8O0F1UpQ/tvukSHLCb2zvDybF0x9/y8hoXAVWPtpN1q', '085780539197', 'seeker', NULL, NOW() - INTERVAL 114 DAY),
(39, 'Clarissa Hakim', 'clarissa.hakim@mail.test', '$2y$10$39tiDivNyrnOO99eFKbTJ.czIc85nTJPrZTMGSHJah.BozwhTGMSW', '082348296721', 'seeker', NULL, NOW() - INTERVAL 84 DAY),
(40, 'Gilang Situmorang', 'gilang.situmorang@mail.test', '$2y$10$M8Oyfq5wGOaq2qJyl7JQdesl0.MLb45VMYSQgmF0wqHwRp4sguFT2', '085293878220', 'seeker', NULL, NOW() - INTERVAL 84 DAY),
(41, 'Anisa Wardhana', 'anisa.wardhana@mail.test', '$2y$10$kxW83FOBcunOR9qDUJ5yEex2e3pHhJd4LSvEl350uLjYx3zt6fxo2', '084280731231', 'seeker', NULL, NOW() - INTERVAL 114 DAY),
(42, 'Reza Kurniawan', 'reza.kurniawan@mail.test', '$2y$10$jnGuy2d/4CNju1HWXDdp1es9XhFY0R7KDl0iP9Pd35P7P1jcvFzfO', '089716817850', 'seeker', NULL, NOW() - INTERVAL 111 DAY),
(43, 'Melinda Maulana', 'melinda.maulana@mail.test', '$2y$10$jhSQ1efmLymSXAgvlV256u1d3ibAaAYIfC7KTjy9rtdEa4OieJe1G', '088745351784', 'seeker', NULL, NOW() - INTERVAL 101 DAY),
(44, 'Hafiz Utami', 'hafiz.utami@mail.test', '$2y$10$tqXpK9WzwgcqnWDEdsKsFOQsVRUF36zVI.mj8S8qHhARoeGVJTutK', '088096776107', 'seeker', NULL, NOW() - INTERVAL 91 DAY),
(45, 'Tiara Ramadhan', 'tiara.ramadhan@mail.test', '$2y$10$ryzKqpn0Nbpzjh1BwNZhDeXYJ2NIUef3.i6J8c2483k83sG22XDJ2', '085150521442', 'seeker', NULL, NOW() - INTERVAL 111 DAY),
(46, 'Fikri Wulandari', 'fikri.wulandari@mail.test', '$2y$10$5ltc9JiYgkn39jLDQP9ezO5xvtD8S31yaDOppNnc4ZBoNm5gWW7Rq', '087976897600', 'seeker', NULL, NOW() - INTERVAL 116 DAY),
(47, 'Vania Wijayanti', 'vania.wijayanti@mail.test', '$2y$10$Bn6h.1WSELWxZ183t89TK.TIPccED5B1rx/jCSBUWrb2Vv5FKKU2G', '088024103091', 'seeker', NULL, NOW() - INTERVAL 88 DAY),
(48, 'Ilham Setiadi', 'ilham.setiadi@mail.test', '$2y$10$JDjqeQ.1EFBmpbywPoL0Au9NSQsn2i/77OhAueTBhpustldUaT6ve', '087228506179', 'seeker', NULL, NOW() - INTERVAL 77 DAY),
(49, 'Keisha Putri', 'keisha.putri@mail.test', '$2y$10$3fPCFEWDDlihni1QN9I4kO0hzoKZwogjRG5.o8hLokQTudDBC3G5.', '084322214931', 'seeker', NULL, NOW() - INTERVAL 68 DAY),
(50, 'Raka Firmansyah', 'raka.firmansyah@mail.test', '$2y$10$cZaZ/.9YfDtStOcx34IaC.ushCYZx7EKGmw1jonQR5aSb1EGUmsTm', '085066855220', 'seeker', NULL, NOW() - INTERVAL 112 DAY),
(51, 'Amelia Santoso', 'amelia.santoso@mail.test', '$2y$10$2f5EQ2.FB1QV55zw7fih2u55XHzalTwX2ZRDGBdX06jyPrYqsxQAC', '084833958934', 'seeker', NULL, NOW() - INTERVAL 70 DAY),
(52, 'Daffa Anggraeni', 'daffa.anggraeni@mail.test', '$2y$10$Xal6KdE0rdaj6lkensxv2epRJpGQmXgmutyi0L1GWq.EEWaIecOWa', '084463845462', 'seeker', NULL, NOW() - INTERVAL 107 DAY),
(53, 'Jessica Hidayat', 'jessica.hidayat@mail.test', '$2y$10$OuK8JQ5WEqduul34nDIcbefry72CUbmHFB2WBhCFelKKerFr5pWdC', '085786214068', 'seeker', NULL, NOW() - INTERVAL 77 DAY),
(54, 'Bima Tanjung', 'bima.tanjung@mail.test', '$2y$10$ELu.MlJdiAF5NiihYc3k6.HDMlXgvCVUJREdCXefGa8xPFrXu6CGG', '088295083659', 'seeker', NULL, NOW() - INTERVAL 78 DAY),
(55, 'Larasati Purnomo', 'larasati.purnomo@mail.test', '$2y$10$4KGDIOohI/8i4j.pUv7Iz.3rVHTSZpK8f8uPlDsQDPttnHvAPjGLS', '088153958457', 'seeker', NULL, NOW() - INTERVAL 118 DAY),
(56, 'Naufal Siregar', 'naufal.siregar@mail.test', '$2y$10$HrTaT3GA6cvS5YGe3bohCO6vbG9XsCgzXVCJr/AEZSJMm4j.EnGDu', '084914983865', 'seeker', NULL, NOW() - INTERVAL 70 DAY),
(57, 'Grace Lestari', 'grace.lestari@mail.test', '$2y$10$hM6Rp1adBW0ndLGXv4o7nOgQBk5zZhCW3kBStT3yJYQyTs98dzB8G', '088571525148', 'seeker', NULL, NOW() - INTERVAL 72 DAY),
(58, 'Zaki Simanjuntak', 'zaki.simanjuntak@mail.test', '$2y$10$/nu6HJXANRHqvFcgN0hXZOqIq0qzy5UO4mNb6p9vc9fKyiaeQzsUK', '085767352644', 'seeker', NULL, NOW() - INTERVAL 72 DAY),
(59, 'Olivia Halim', 'olivia.halim@mail.test', '$2y$10$bCyAArlkBYHAQA7P7cAh4OytUmKPSmysYeLhpgRZNM6PgCHr7Zg/q', '089144101968', 'seeker', NULL, NOW() - INTERVAL 98 DAY),
(60, 'Farhan Permata', 'farhan.permata@mail.test', '$2y$10$LiPZtoWCs6pIVVlhryraZOKOVujvdmcQHvUKen94bcMFCK4W/z/8S', '087689955115', 'seeker', NULL, NOW() - INTERVAL 119 DAY),
(61, 'Shinta Saputra', 'shinta.saputra@mail.test', '$2y$10$QcvscoXjexa.L3rarhsPNuPLSMTIj2wCGC/JMwzf/y1j/Y8rOlL6G', '082574601058', 'seeker', NULL, NOW() - INTERVAL 99 DAY),
(62, 'Kevin Nasution', 'kevin.nasution@mail.test', '$2y$10$bAo3Z9EyV4yzSE2g8Y.WoeHMiA6wtS7uf/EvvExoZYMKctXFbJvQy', '086879931505', 'seeker', NULL, NOW() - INTERVAL 73 DAY),
(63, 'Putri Gunadi', 'putri.gunadi@mail.test', '$2y$10$zkk7d7oIj26wI.CIxCaIOetvT.qKQlrXkiEGnIYY9V7.PBxUswQM6', '084876061813', 'seeker', NULL, NOW() - INTERVAL 77 DAY),
(64, 'Rangga Kusnadi', 'rangga.kusnadi@mail.test', '$2y$10$yUV.MaFd52J2z/ZztGoo6OjPS9xIcZJMOIhisBIWEvBV000tu6MuS', '088785947598', 'seeker', NULL, NOW() - INTERVAL 86 DAY),
(65, 'Dinda Pratiwi', 'dinda.pratiwi@mail.test', '$2y$10$sSFqvqGaP0MDjejY4UEqruzgZeiN01sz64HKa9Nc9hKE/Z5kfpGrC', '082511152165', 'seeker', NULL, NOW() - INTERVAL 115 DAY),
(66, 'Hana Hakim', 'hana.hakim@mail.test', '$2y$10$/SFK.H55VawID8f/0QgA3eATCeiJfpsJ9o0nc5hpHnQF7UE5npvhO', '085614168496', 'seeker', NULL, NOW() - INTERVAL 72 DAY);

-- Companies (two are not verified yet, so their jobs are hidden)
INSERT INTO `companies` (company_id, owner_id, name, industry, city, website, about, join_code, is_verified, created_at) VALUES
(1, 2, 'PT Sinar Data Teknologi', 'Information Technology', 'Jakarta', 'https://sinardata.test', 'We build custom software and data solutions for Indonesian retailers and logistics companies. Our team of 80 engineers works hybrid from our office in South Jakarta.', 'SND7K2QX', 1, NOW() - INTERVAL 84 DAY),
(2, 5, 'CV Maju Logistik', 'Logistics', 'Surabaya', 'https://majulogistik.test', 'Regional freight and warehousing company serving East Java and Bali since 2012.', 'MJL4T9BW', 1, NOW() - INTERVAL 72 DAY),
(3, 7, 'PT Cahaya Kreatif Studio', 'Creative Agency', 'Bandung', 'https://cahayakreatif.test', 'A young creative studio for branding, illustration and motion design.', 'CKS2H8RN', 0, NOW() - INTERVAL 3 DAY),
(4, 8, 'PT Nusa Kopi Lestari', 'Food & Beverage', 'Yogyakarta', 'https://nusakopi.test', 'Coffee shop chain with 14 outlets in Yogyakarta and Central Java, sourcing beans directly from local farmers.', 'NKL6P3VD', 1, NOW() - INTERVAL 71 DAY),
(5, 10, 'PT Arunika Finansial', 'Financial Services', 'Jakarta', 'https://arunika.test', 'Licensed financing company helping small businesses get working capital.', 'ARF9M5ZC', 1, NOW() - INTERVAL 73 DAY),
(6, 12, 'PT Bumi Hijau Agro', 'Agriculture & Processing', 'Medan', 'https://bumihijau.test', 'Palm-free vegetable oil and spice processing company working with smallholder farmers in North Sumatra.', 'BHA3W7KE', 1, NOW() - INTERVAL 80 DAY),
(7, 13, 'PT Lentera Edukasi Indonesia', 'Education', 'Malang', 'https://lentera.test', 'Learning center and online course provider for junior and senior high school students.', 'LEI8D2JT', 1, NOW() - INTERVAL 84 DAY),
(8, 15, 'PT Samudra Retail Nusantara', 'Retail', 'Semarang', 'https://samudraretail.test', 'Household goods retailer with 30 stores across Central Java.', 'SRN5Q4HM', 1, NOW() - INTERVAL 78 DAY),
(9, 17, 'PT Prima Mesin Presisi', 'Manufacturing', 'Bekasi', 'https://primamesin.test', 'Precision metal parts manufacturer for the automotive industry.', 'PMP2X9LA', 1, NOW() - INTERVAL 83 DAY),
(10, 18, 'PT Rumah Desain Kita', 'Design & Architecture', 'Denpasar', 'https://rumahdesain.test', 'Interior and brand design studio working with hotels and cafes across Bali.', 'RDK7B6GU', 1, NOW() - INTERVAL 77 DAY),
(11, 19, 'PT Teknologi Pangan Sejahtera', 'Food Manufacturing', 'Tangerang', 'https://pangansejahtera.test', 'Producer of healthy packaged snacks distributed to modern retail across Indonesia.', 'TPS4N8YF', 1, NOW() - INTERVAL 74 DAY),
(12, 21, 'PT Jaya Sentosa Express', 'Courier & Delivery', 'Jakarta', 'https://jayasentosa.test', 'Same-day courier service for e-commerce sellers in Greater Jakarta.', 'JSE9R3CV', 1, NOW() - INTERVAL 81 DAY),
(13, 23, 'CV Karya Muda Digital', 'Digital Marketing Agency', 'Yogyakarta', 'https://karyamuda.test', 'Small digital agency run by young creators, helping local brands grow online.', 'KMD6L2WP', 1, NOW() - INTERVAL 71 DAY),
(14, 24, 'PT Mitra Layanan Prima', 'Customer Service Outsourcing', 'Bandung', 'https://mitralayanan.test', 'Contact center services for banks, telcos and e-commerce, with an inclusive hiring program for people with disabilities.', 'MLP3J7TS', 1, NOW() - INTERVAL 76 DAY),
(15, 26, 'PT Kilau Properti Indah', 'Property', 'Jakarta', 'https://kilauproperti.test', 'Property marketing company.', 'KPI8F5QB', 0, NOW() - INTERVAL 5 DAY);

-- Job seeker profiles
INSERT INTO `seeker_profiles` (user_id, headline, city, skills, summary) VALUES
(27, 'Fresh graduate in Information Systems', 'Jakarta', 'PHP, MySQL, JavaScript, HTML & CSS, Git, Testing', 'Information Systems graduate (2026) who enjoys building small web apps and finding bugs before users do. Led the tech division of my campus student association and built a booking system for a local clinic as my final project. Looking for my first full-time role in web development or QA.'),
(28, 'Digital marketing specialist, 4 years', 'Bandung', 'Social media, Copywriting, Meta Ads, Market research, Canva, Public speaking', 'Marketing professional with four years of experience growing local brands on social media. I plan content, run paid campaigns on small budgets and report results in plain numbers. Open to hybrid roles in Bandung or remote.'),
(29, NULL, NULL, NULL, NULL),
(30, 'Aspiring QA engineer', 'Bekasi', 'PHP, Figma, MySQL, Git', 'Information Systems graduate with 3 years of work experience, based in Bekasi. Looking for a role with fair pay and room to grow.'),
(31, 'Fresh graduate in Finance', 'Yogyakarta', 'Excel, Bookkeeping, Tax reporting', 'Fresh graduate in Finance based in Yogyakarta. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(32, 'Digital marketing enthusiast', 'Semarang', 'Meta Ads, Market research, Social media, Canva, Public speaking', 'Fresh graduate in Management based in Semarang. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(33, 'Fresh graduate in Visual Communication Design', 'Bekasi', 'Branding, Motion graphics, Photography, Illustration', 'Visual Communication Design graduate with 5 years of work experience, based in Bekasi. Looking for a role with fair pay and room to grow.'),
(34, 'Industrial engineering graduate', 'Denpasar', 'SAP basics, Excel, Route planning, Lean, Reporting', 'Logistics Management graduate with 6 years of work experience, based in Denpasar. Looking for a role with fair pay and room to grow.'),
(35, 'Fresh graduate in English Education', 'Surabaya', 'English, Teaching, Public speaking', 'Fresh graduate in English Education based in Surabaya. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(36, 'Barista and service crew', 'Bekasi', 'Barista, Food safety, Customer service', 'Hospitality graduate with 5 years of work experience, based in Bekasi. Looking for a role with fair pay and room to grow.'),
(37, 'Production staff', 'Medan', 'AutoCAD, Machine maintenance, K3 safety', 'Fresh graduate in Chemical Engineering based in Medan. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(38, 'Junior web developer', 'Denpasar', 'Git, JavaScript, SQL', 'Informatics graduate with 2 years of work experience, based in Denpasar. Looking for a role with fair pay and room to grow.'),
(39, 'Accounting graduate', 'Malang', 'Excel, Financial statements, Budgeting, Accurate', 'Accounting graduate with 4 years of work experience, based in Malang. Looking for a role with fair pay and room to grow.'),
(40, 'Fresh graduate in Management', 'Surabaya', 'Copywriting, Meta Ads, Public speaking, Market research, Canva', 'Management graduate with 5 years of work experience, based in Surabaya. Looking for a role with fair pay and room to grow.'),
(41, 'Graphic designer', 'Tangerang', 'Illustration, Video editing, Motion graphics, Layout', 'Visual Communication Design graduate with 4 years of work experience, based in Tangerang. Looking for a role with fair pay and room to grow.'),
(42, 'Fresh graduate in Industrial Engineering', 'Medan', 'SAP basics, Reporting, Lean', 'Fresh graduate in Industrial Engineering based in Medan. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(43, 'Private tutor', 'Malang', 'English, Canva, Lesson planning, Teaching, Public speaking', 'English Education graduate with 6 years of work experience, based in Malang. Looking for a role with fair pay and room to grow.'),
(44, 'Barista and service crew', 'Semarang', 'English, Barista, Customer service, Food safety', 'Fresh graduate in Culinary Arts based in Semarang. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(45, 'Fresh graduate in Chemical Engineering', 'Medan', 'AutoCAD, Quality control, Machine maintenance, Problem solving', 'Fresh graduate in Chemical Engineering based in Medan. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(46, 'Fresh graduate in Information Systems', 'Denpasar', 'SQL, JavaScript, Testing, PHP, HTML & CSS', 'Fresh graduate in Information Systems based in Denpasar. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(47, 'Accounting graduate', 'Bandung', 'Financial statements, Accurate, Tax reporting, Bookkeeping', 'Fresh graduate in Finance based in Bandung. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(48, 'Content creator', 'Tangerang', 'Canva, Meta Ads, Social media, Market research, Public speaking', 'Fresh graduate in Communication Science based in Tangerang. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(49, 'Graphic designer', 'Bekasi', 'Illustration, Photography, Branding, Video editing, Motion graphics', 'Fresh graduate in Interior Design based in Bekasi. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(50, 'Fresh graduate in Logistics Management', 'Bandung', 'Excel, Inventory, Reporting, SAP basics', 'Logistics Management graduate with 1 years of work experience, based in Bandung. Looking for a role with fair pay and room to grow.'),
(51, 'English teacher', 'Surabaya', 'English, Teaching, Lesson planning, Public speaking, Canva', 'Fresh graduate in Primary Teacher Education based in Surabaya. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(52, 'Barista and service crew', 'Denpasar', 'Cashier, English, Barista', 'Culinary Arts graduate with 2 years of work experience, based in Denpasar. Looking for a role with fair pay and room to grow.'),
(53, 'Production staff', 'Yogyakarta', 'AutoCAD, Machine maintenance, Problem solving, K3 safety', 'Fresh graduate in Mechanical Engineering based in Yogyakarta. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(54, 'Aspiring QA engineer', 'Medan', 'HTML & CSS, Python, Git', 'Fresh graduate in Information Systems based in Medan. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(55, 'Accounting graduate', 'Bekasi', 'Bookkeeping, Financial statements, Accurate, Budgeting', 'Fresh graduate in Finance based in Bekasi. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(56, 'Content creator', 'Semarang', 'Market research, Social media, Canva, Public speaking', 'Fresh graduate in Marketing based in Semarang. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(57, 'Fresh graduate in Visual Communication Design', 'Tangerang', 'Motion graphics, Photography, Illustration, Branding', 'Visual Communication Design graduate with 2 years of work experience, based in Tangerang. Looking for a role with fair pay and room to grow.'),
(58, 'Logistics staff', 'Surabaya', 'Lean, Route planning, Excel', 'Fresh graduate in Industrial Engineering based in Surabaya. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(59, 'Fresh graduate in Primary Teacher Education', 'Semarang', 'Teaching, Public speaking, English, Lesson planning', 'Primary Teacher Education graduate with 1 years of work experience, based in Semarang. Looking for a role with fair pay and room to grow.'),
(60, 'Barista and service crew', 'Bandung', 'Customer service, Barista, Food safety, English', 'Culinary Arts graduate with 3 years of work experience, based in Bandung. Looking for a role with fair pay and room to grow.'),
(61, 'Mechanical engineering graduate', 'Semarang', 'Problem solving, AutoCAD, Machine maintenance', 'Chemical Engineering graduate with 6 years of work experience, based in Semarang. Looking for a role with fair pay and room to grow.'),
(62, 'Fresh graduate in Informatics', 'Yogyakarta', 'HTML & CSS, SQL, Figma, Testing, JavaScript', 'Informatics graduate with 6 years of work experience, based in Yogyakarta. Looking for a role with fair pay and room to grow.'),
(63, 'Junior accountant', 'Surabaya', 'Financial statements, Excel, Budgeting', 'Accounting graduate with 4 years of work experience, based in Surabaya. Looking for a role with fair pay and room to grow.'),
(64, 'Fresh graduate in Marketing', 'Bekasi', 'Social media, Public speaking, Copywriting, Canva, Market research', 'Fresh graduate in Marketing based in Bekasi. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(65, 'Visual storyteller', 'Bandung', 'Photography, Motion graphics, Illustration, Branding, Layout', 'Fresh graduate in Interior Design based in Bandung. Active in campus organizations and eager to learn in a team that gives clear feedback.'),
(66, 'Fresh graduate in Industrial Engineering', 'Malang', 'Inventory, Reporting, Lean, Excel, SAP basics', 'Industrial Engineering graduate with 1 years of work experience, based in Malang. Looking for a role with fair pay and room to grow.');

-- Education
INSERT INTO `educations` (user_id, school, degree, major, gpa, start_year, end_year) VALUES
(27, 'BINUS University', 'S1', 'Information Systems', 3.62, 2022, 2026),
(27, 'SMA Negeri 8 Jakarta', 'SMA/SMK', 'Science', NULL, 2019, 2022),
(28, 'Universitas Padjadjaran', 'S1', 'Communication Science', 3.48, 2016, 2020),
(30, 'Universitas Kristen Petra', 'D3', 'Information Systems', 3.27, 2020, 2023),
(31, 'Universitas Sumatera Utara', 'S1', 'Finance', 3.76, 2022, 2026),
(32, 'Institut Teknologi Bandung', 'S1', 'Management', 3.71, 2022, 2026),
(33, 'Universitas Gadjah Mada', 'S1', 'Visual Communication Design', 2.95, 2017, 2021),
(34, 'Institut Teknologi Sepuluh Nopember', 'D3', 'Logistics Management', 3.04, 2017, 2020),
(35, 'Universitas Udayana', 'S1', 'English Education', 3.01, 2022, 2026),
(36, 'Institut Teknologi Bandung', 'S1', 'Hospitality', 3.31, 2017, 2021),
(37, 'Universitas Kristen Petra', 'S1', 'Chemical Engineering', 3.15, 2022, 2026),
(38, 'Universitas Padjadjaran', 'D3', 'Informatics', 3.36, 2021, 2024),
(39, 'BINUS University', 'S1', 'Accounting', 3.45, 2018, 2022),
(40, 'Universitas Diponegoro', 'D3', 'Management', 3.85, 2018, 2021),
(41, 'Universitas Indonesia', 'S1', 'Visual Communication Design', 3.11, 2018, 2022),
(42, 'BINUS University', 'S1', 'Industrial Engineering', 2.9, 2022, 2026),
(43, 'Institut Teknologi Bandung', 'S1', 'English Education', 3.78, 2016, 2020),
(44, 'Universitas Sumatera Utara', 'D3', 'Culinary Arts', 3.54, 2023, 2026),
(45, 'Universitas Gadjah Mada', 'S1', 'Chemical Engineering', 3.64, 2022, 2026),
(46, 'Universitas Diponegoro', 'S1', 'Information Systems', 3.14, 2022, 2026),
(47, 'Universitas Padjadjaran', 'S1', 'Finance', 3.2, 2022, 2026),
(48, 'Universitas Padjadjaran', 'S1', 'Communication Science', 3.35, 2022, 2026),
(49, 'BINUS University', 'S1', 'Interior Design', 3, 2022, 2026),
(50, 'Universitas Indonesia', 'D3', 'Logistics Management', 3.19, 2022, 2025),
(51, 'Universitas Brawijaya', 'S1', 'Primary Teacher Education', 3.57, 2022, 2026),
(52, 'Telkom University', 'S1', 'Culinary Arts', 3.75, 2020, 2024),
(53, 'Universitas Brawijaya', 'S1', 'Mechanical Engineering', 3.25, 2022, 2026),
(54, 'Universitas Kristen Petra', 'S1', 'Information Systems', 2.99, 2022, 2026),
(55, 'Politeknik Negeri Jakarta', 'S1', 'Finance', 3.62, 2022, 2026),
(56, 'Universitas Brawijaya', 'S1', 'Marketing', 3.26, 2022, 2026),
(57, 'Universitas Udayana', 'S1', 'Visual Communication Design', 3.85, 2020, 2024),
(58, 'Universitas Udayana', 'S1', 'Industrial Engineering', 3.02, 2022, 2026),
(59, 'Politeknik Negeri Jakarta', 'S1', 'Primary Teacher Education', 3.8, 2021, 2025),
(60, 'BINUS University', 'D3', 'Culinary Arts', 3.67, 2020, 2023),
(61, 'Universitas Sumatera Utara', 'S1', 'Chemical Engineering', 3.03, 2016, 2020),
(62, 'Telkom University', 'S1', 'Informatics', 3.44, 2016, 2020),
(63, 'Institut Teknologi Bandung', 'S1', 'Accounting', 3.27, 2018, 2022),
(64, 'Universitas Kristen Petra', 'S1', 'Marketing', 3.57, 2022, 2026),
(65, 'Institut Teknologi Sepuluh Nopember', 'S1', 'Interior Design', 3.38, 2022, 2026),
(66, 'Politeknik Negeri Jakarta', 'D3', 'Industrial Engineering', 3.53, 2022, 2025);

-- Experience
INSERT INTO `experiences` (user_id, title, organization, type, start_date, end_date, description) VALUES
(27, 'Head of Technology Division', 'Information Systems Student Association', 'organization', '2024-02-01', '2025-02-28', 'Led a team of 8 members, organized two coding bootcamps for 120 first-year students, and maintained the association website.'),
(27, 'Web Developer (Final Project)', 'Klinik Sehat Bersama', 'project', '2025-08-01', '2026-01-31', 'Built a PHP and MySQL appointment booking system used by a small clinic, including an admin dashboard and payment confirmation.'),
(27, 'IT Support Intern', 'PT Sinar Data Teknologi', 'internship', '2025-06-01', '2025-08-31', 'Handled laptop and account issues for 80 employees and documented common fixes in a shared guide.'),
(28, 'Digital Marketing Specialist', 'CV Rasa Bandung', 'job', '2022-03-01', NULL, 'Grew Instagram followers from 4,000 to 38,000 and cut cost per lead by 35% with small-budget ads.'),
(28, 'Social Media Officer', 'Toko Batik Sekar', 'job', '2020-08-01', '2022-02-28', 'Planned the content calendar and handled customer messages for three marketplace stores.'),
(30, 'Specialist', 'CV Sejahtera Bersama', 'job', '2023-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(31, 'Member, Public Relations Division', 'Student Executive Board', 'organization', '2024-03-01', '2025-03-01', 'Helped organize campus events and managed the division social media.'),
(32, 'Intern', 'Koperasi Maju Bersama', 'internship', '2025-06-01', '2025-08-31', 'Three-month internship supporting daily operations and reporting.'),
(33, 'Specialist', 'PT Mandiri Jaya Abadi', 'job', '2021-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(34, 'Staff', 'PT Lintas Nusa Mandiri', 'job', '2020-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(35, 'Member, Public Relations Division', 'Student Executive Board', 'organization', '2024-03-01', '2025-03-01', 'Helped organize campus events and managed the division social media.'),
(35, 'Intern', 'PT Mandiri Jaya Abadi', 'internship', '2025-06-01', '2025-08-31', 'Three-month internship supporting daily operations and reporting.'),
(36, 'Associate', 'PT Mandiri Jaya Abadi', 'job', '2021-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(37, 'Member, Public Relations Division', 'Student Executive Board', 'organization', '2024-03-01', '2025-03-01', 'Helped organize campus events and managed the division social media.'),
(38, 'Associate', 'PT Cipta Karya Utama', 'job', '2024-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(39, 'Specialist', 'PT Mandiri Jaya Abadi', 'job', '2022-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(40, 'Specialist', 'CV Sejahtera Bersama', 'job', '2021-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(41, 'Staff', 'PT Cipta Karya Utama', 'job', '2022-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(42, 'Intern', 'Koperasi Maju Bersama', 'internship', '2025-06-01', '2025-08-31', 'Three-month internship supporting daily operations and reporting.'),
(42, 'Volunteer Teacher', 'Gerakan Mengajar Desa', 'volunteer', '2024-07-01', '2024-08-15', 'Taught basic computer and English skills to elementary students in a village program.'),
(43, 'Associate', 'PT Cipta Karya Utama', 'job', '2020-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(44, 'Member, Public Relations Division', 'Student Executive Board', 'organization', '2024-03-01', '2025-03-01', 'Helped organize campus events and managed the division social media.'),
(44, 'Volunteer Teacher', 'Gerakan Mengajar Desa', 'volunteer', '2024-07-01', '2024-08-15', 'Taught basic computer and English skills to elementary students in a village program.'),
(45, 'Member, Public Relations Division', 'Student Executive Board', 'organization', '2024-03-01', '2025-03-01', 'Helped organize campus events and managed the division social media.'),
(48, 'Member, Public Relations Division', 'Student Executive Board', 'organization', '2024-03-01', '2025-03-01', 'Helped organize campus events and managed the division social media.'),
(48, 'Intern', 'Dinas Kominfo Kota', 'internship', '2025-06-01', '2025-08-31', 'Three-month internship supporting daily operations and reporting.'),
(48, 'Volunteer Teacher', 'Gerakan Mengajar Desa', 'volunteer', '2024-07-01', '2024-08-15', 'Taught basic computer and English skills to elementary students in a village program.'),
(49, 'Member, Public Relations Division', 'Student Executive Board', 'organization', '2024-03-01', '2025-03-01', 'Helped organize campus events and managed the division social media.'),
(49, 'Volunteer Teacher', 'Gerakan Mengajar Desa', 'volunteer', '2024-07-01', '2024-08-15', 'Taught basic computer and English skills to elementary students in a village program.'),
(50, 'Specialist', 'PT Cipta Karya Utama', 'job', '2025-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(51, 'Member, Public Relations Division', 'Student Executive Board', 'organization', '2024-03-01', '2025-03-01', 'Helped organize campus events and managed the division social media.'),
(52, 'Specialist', 'PT Cipta Karya Utama', 'job', '2024-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(53, 'Member, Public Relations Division', 'Student Executive Board', 'organization', '2024-03-01', '2025-03-01', 'Helped organize campus events and managed the division social media.'),
(53, 'Intern', 'PT Mandiri Jaya Abadi', 'internship', '2025-06-01', '2025-08-31', 'Three-month internship supporting daily operations and reporting.'),
(54, 'Intern', 'Dinas Kominfo Kota', 'internship', '2025-06-01', '2025-08-31', 'Three-month internship supporting daily operations and reporting.'),
(54, 'Volunteer Teacher', 'Gerakan Mengajar Desa', 'volunteer', '2024-07-01', '2024-08-15', 'Taught basic computer and English skills to elementary students in a village program.'),
(55, 'Member, Public Relations Division', 'Student Executive Board', 'organization', '2024-03-01', '2025-03-01', 'Helped organize campus events and managed the division social media.'),
(55, 'Intern', 'Koperasi Maju Bersama', 'internship', '2025-06-01', '2025-08-31', 'Three-month internship supporting daily operations and reporting.'),
(56, 'Intern', 'Koperasi Maju Bersama', 'internship', '2025-06-01', '2025-08-31', 'Three-month internship supporting daily operations and reporting.'),
(57, 'Associate', 'CV Sejahtera Bersama', 'job', '2024-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(58, 'Intern', 'Koperasi Maju Bersama', 'internship', '2025-06-01', '2025-08-31', 'Three-month internship supporting daily operations and reporting.'),
(59, 'Staff', 'PT Lintas Nusa Mandiri', 'job', '2025-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(60, 'Specialist', 'CV Sejahtera Bersama', 'job', '2023-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(61, 'Officer', 'PT Mandiri Jaya Abadi', 'job', '2020-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(62, 'Staff', 'PT Lintas Nusa Mandiri', 'job', '2020-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(63, 'Associate', 'CV Sejahtera Bersama', 'job', '2022-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.'),
(64, 'Member, Public Relations Division', 'Student Executive Board', 'organization', '2024-03-01', '2025-03-01', 'Helped organize campus events and managed the division social media.'),
(64, 'Intern', 'CV Sejahtera Bersama', 'internship', '2025-06-01', '2025-08-31', 'Three-month internship supporting daily operations and reporting.'),
(65, 'Member, Public Relations Division', 'Student Executive Board', 'organization', '2024-03-01', '2025-03-01', 'Helped organize campus events and managed the division social media.'),
(66, 'Specialist', 'PT Cipta Karya Utama', 'job', '2025-02-01', NULL, 'Handled daily tasks in the team and helped improve reporting and processes.');

-- Certificates (files are in uploads/certificates)
INSERT INTO `certificates` (user_id, title, issuer, issued_date, file_name, uploaded_at) VALUES
(28, 'Digital Marketing Fundamentals', 'Lentera Academy', '2023-05-20', 'seed_cert_01.pdf', NOW() - INTERVAL 16 DAY),
(28, 'Certified Social Media Strategist', 'Asosiasi Pemasar Digital Indonesia', '2024-09-10', 'seed_cert_02.pdf', NOW() - INTERVAL 15 DAY),
(28, 'Public Speaking for Professionals', 'Bandung Communication Club', '2021-11-02', 'seed_cert_03.pdf', NOW() - INTERVAL 10 DAY),
(27, 'Web Development Bootcamp', 'Information Systems Student Association', '2024-12-15', 'seed_cert_04.pdf', NOW() - INTERVAL 20 DAY),
(35, 'English Proficiency (Intermediate)', 'Lentera Academy', '2023-09-15', 'seed_cert_05.pdf', NOW() - INTERVAL 16 DAY),
(42, 'English Proficiency (Intermediate)', 'Lentera Academy', '2024-05-15', 'seed_cert_06.pdf', NOW() - INTERVAL 28 DAY),
(43, 'Basic Bookkeeping', 'Balai Latihan Kerja Kota', '2023-03-15', 'seed_cert_07.pdf', NOW() - INTERVAL 30 DAY),
(49, 'Microsoft Office Specialist Training', 'Pusat Pelatihan Kerja Daerah', '2025-04-15', 'seed_cert_08.pdf', NOW() - INTERVAL 29 DAY),
(50, 'Microsoft Office Specialist Training', 'Balai Latihan Kerja Kota', '2025-04-15', 'seed_cert_09.pdf', NOW() - INTERVAL 28 DAY),
(51, 'Microsoft Office Specialist Training', 'Lentera Academy', '2025-01-15', 'seed_cert_10.pdf', NOW() - INTERVAL 16 DAY);

-- Jobs (a few closed, a few past their deadline, one removed after a report)
INSERT INTO `jobs` (job_id, company_id, category_id, posted_by, title, description, requirements, job_type, work_mode, city, salary_min, salary_max, is_fresh_grad, is_disability_friendly, accommodation_note, has_bpjs, deadline, status, created_at) VALUES
(1, 1, 2, 3, 'Junior Web Developer', 'Build and maintain web features with PHP, MySQL and JavaScript together with senior developers. You will fix bugs, write clean code and learn our code review process.', 'Bachelor''s degree in Computer Science, Information Systems or similar
Understands HTML, CSS, JavaScript and basic PHP
Knows basic SQL and Git
Portfolio or campus projects are a plus
Fresh graduates are welcome', 'Full-time', 'Hybrid', 'Jakarta', 7000000, 10000000, 1, 1, 'Ramp access, accessible restroom and a buddy for the first month.', 1, CURDATE() + INTERVAL 15 DAY, 'open', NOW() - INTERVAL 32 DAY),
(2, 1, 2, 4, 'Backend Developer (PHP)', 'Design and build APIs and services for our internal and client applications. Own features from database design to deployment and help junior developers grow.', 'At least 2 years of backend experience with PHP
Solid SQL and database design skills
Familiar with REST APIs, Git and Linux servers
Able to explain technical decisions clearly', 'Full-time', 'Hybrid', 'Jakarta', 10000000, 15000000, 0, 1, 'Screen reader friendly tools and flexible hours.', 1, CURDATE() + INTERVAL 24 DAY, 'open', NOW() - INTERVAL 32 DAY),
(3, 1, 2, 3, 'IT Support Intern', 'Help employees with laptops, accounts, printers and network issues, keep the asset inventory up to date, and learn how a corporate IT team works.', 'Final-year student or fresh graduate in IT or a related field
Basic knowledge of Windows and networking
Friendly and patient when helping others
6-month internship with monthly allowance', 'Internship', 'Onsite', 'Jakarta', 2000000, 3000000, 1, 0, NULL, 0, CURDATE() + INTERVAL 14 DAY, 'open', NOW() - INTERVAL 33 DAY),
(4, 1, 2, 3, 'QA Tester', 'Test new features before release, write clear test cases and bug reports, and work closely with developers to keep our products reliable.', 'Diploma or bachelor''s degree in IT or a related field
Careful, curious and good at writing step-by-step reports
Basic SQL is a plus
Fresh graduates are welcome', 'Full-time', 'Remote', 'Jakarta', 6500000, 9000000, 1, 0, NULL, 1, CURDATE() + INTERVAL 35 DAY, 'open', NOW() - INTERVAL 42 DAY),
(5, 1, 2, 3, 'Data Analyst', 'Turn sales and operations data into dashboards and recommendations for management. Clean data, run analyses and present findings in plain language.', 'At least 1 year of experience in data analysis
Strong SQL and spreadsheet skills
Experience with a BI or visualization tool
Clear communicator', 'Full-time', 'Hybrid', 'Jakarta', 9000000, 13000000, 0, 0, NULL, 1, CURDATE() + INTERVAL 44 DAY, 'open', NOW() - INTERVAL 44 DAY),
(6, 1, 1, 4, 'Administrative Assistant', 'Support daily office operations: manage schedules, prepare documents and simple reports, handle incoming calls and emails, and keep physical and digital files organized.', 'Diploma or bachelor''s degree in any field
Comfortable with spreadsheets and word processors
Organized, detail oriented and clear in writing
Fresh graduates are welcome', 'Full-time', 'Onsite', 'Jakarta', 4750000, 6000000, 1, 1, 'Wheelchair-accessible office and restroom.', 1, CURDATE() - INTERVAL 8 DAY, 'open', NOW() - INTERVAL 32 DAY),
(7, 1, 7, 2, 'UI/UX Designer', 'Research user needs, design wireframes and high-fidelity screens for web and mobile, and test designs with real users.', 'At least 2 years of UI/UX experience
Portfolio with case studies
Skilled in a modern design and prototyping tool
Understands basic HTML and CSS limits', 'Full-time', 'Remote', 'Jakarta', 8000000, 12000000, 0, 0, NULL, 1, CURDATE() + INTERVAL 10 DAY, 'open', NOW() - INTERVAL 1 DAY),
(8, 2, 6, 5, 'Warehouse Staff', 'Receive, store, pick and pack goods accurately, and keep the warehouse clean and safe.', 'High school or vocational school graduate
Physically fit for standing and lifting work
Willing to work in shifts
Safety shoes and uniform provided by the company', 'Full-time', 'Onsite', 'Surabaya', 4250000, 5250000, 1, 0, NULL, 1, CURDATE() + INTERVAL 17 DAY, 'open', NOW() - INTERVAL 31 DAY),
(9, 2, 6, 6, 'Logistics Admin', 'Prepare shipping documents, update delivery status in the system and coordinate with drivers and the warehouse team.', 'Diploma or bachelor''s degree in any field
Comfortable with spreadsheets
Good communication by phone and chat
Fresh graduates are welcome', 'Full-time', 'Onsite', 'Surabaya', 4750000, 6250000, 1, 0, NULL, 1, CURDATE() + INTERVAL 25 DAY, 'open', NOW() - INTERVAL 40 DAY),
(10, 2, 6, 5, 'Delivery Coordinator', 'Plan daily delivery routes, assign drivers and solve delivery problems quickly.', 'At least 1 year of experience in logistics
Knows the city roads well
Calm problem solver
Has a driving license (SIM A)', 'Full-time', 'Onsite', 'Surabaya', 5250000, 6750000, 0, 0, NULL, 1, CURDATE() + INTERVAL 35 DAY, 'open', NOW() - INTERVAL 24 DAY),
(11, 2, 6, 6, 'Supply Chain Analyst', 'Analyze stock levels, delivery times and costs, and propose improvements to make our supply chain faster and cheaper.', 'Bachelor''s degree in Industrial Engineering or similar
At least 1 year of experience in supply chain or operations
Strong spreadsheet skills
Analytical and structured', 'Full-time', 'Hybrid', 'Surabaya', 7500000, 10500000, 0, 0, NULL, 1, CURDATE() + INTERVAL 16 DAY, 'closed', NOW() - INTERVAL 36 DAY),
(12, 2, 1, 5, 'Data Entry Officer', 'Input and verify customer and transaction data in our internal system, fix inconsistencies, and prepare weekly data summaries for the operations team.', 'High school, vocational school or diploma graduate
Typing speed of at least 40 words per minute
Careful and consistent with repetitive work
12-month contract with a chance of extension', 'Contract', 'Onsite', 'Surabaya', 4250000, 5250000, 1, 0, NULL, 1, CURDATE() + INTERVAL 16 DAY, 'removed', NOW() - INTERVAL 29 DAY),
(13, 3, 7, 7, 'Graphic Designer', 'Design social media posts, print materials and presentation decks that follow our brand guidelines.', 'Diploma or bachelor''s degree in Visual Communication Design or similar
Skilled in a professional design tool
Portfolio required
Fresh graduates with a strong portfolio are welcome', 'Full-time', 'Hybrid', 'Bandung', 4750000, 6750000, 1, 0, NULL, 1, CURDATE() + INTERVAL 19 DAY, 'open', NOW() - INTERVAL 6 DAY),
(14, 3, 7, 7, 'Video Editor', 'Edit short videos for social media and YouTube from raw footage and a brief. Work remotely on a project basis.', 'Skilled in a professional video editing tool
Portfolio of short-form videos
Meets deadlines reliably
Paid per project; range shown is the usual monthly total', 'Freelance', 'Remote', 'Bandung', 3500000, 5000000, 1, 0, NULL, 0, CURDATE() + INTERVAL 26 DAY, 'open', NOW() - INTERVAL 2 DAY),
(15, 3, 7, 7, 'Design Intern', 'Help the design team with layouts, mockups and asset preparation while learning from senior designers.', 'Final-year student or fresh graduate in design
Basic skills in a design tool
Portfolio of campus projects
3 to 6 month internship with allowance', 'Internship', 'Onsite', 'Bandung', 1750000, 2500000, 1, 0, NULL, 0, CURDATE() + INTERVAL 24 DAY, 'open', NOW() - INTERVAL 3 DAY),
(16, 4, 8, 9, 'Barista', 'Prepare coffee and other drinks to our standard recipes, serve customers warmly and keep the bar clean.', 'High school or vocational school graduate
No experience needed; full training provided
Friendly and energetic
Willing to work weekends in shifts', 'Full-time', 'Onsite', 'Yogyakarta', 2750000, 3500000, 1, 0, NULL, 1, CURDATE() + INTERVAL 25 DAY, 'open', NOW() - INTERVAL 33 DAY),
(17, 4, 8, 8, 'Store Supervisor', 'Lead the store team, manage stock and daily sales reports, and make sure every customer gets great service.', 'At least 2 years of retail or F&B experience, including 1 year as a team leader
Good with numbers and reports
Strong leadership
Willing to work in shifts', 'Full-time', 'Onsite', 'Yogyakarta', 4250000, 5250000, 0, 0, NULL, 1, CURDATE() + INTERVAL 24 DAY, 'open', NOW() - INTERVAL 21 DAY),
(18, 4, 8, 8, 'Kitchen Crew', 'Prepare ingredients and dishes, follow food safety rules and keep the kitchen clean.', 'No experience needed; training provided
Able to stand for long periods
Cares about cleanliness
Part-time shifts of 5 to 6 hours', 'Part-time', 'Onsite', 'Yogyakarta', 2750000, 3500000, 1, 1, 'Wheelchair-accessible office and restroom.', 0, CURDATE() + INTERVAL 34 DAY, 'open', NOW() - INTERVAL 48 DAY),
(19, 4, 3, 9, 'Social Media Specialist', 'Plan and publish content across our social media channels, reply to comments and messages, and report monthly performance with ideas to improve.', 'Diploma or bachelor''s degree in communication, marketing or similar
Good writing in Indonesian and English
Basic design or video editing skills
Fresh graduates with an active portfolio are welcome', 'Full-time', 'Hybrid', 'Yogyakarta', 3750000, 5250000, 1, 0, NULL, 1, CURDATE() + INTERVAL 32 DAY, 'open', NOW() - INTERVAL 31 DAY),
(20, 4, 8, 9, 'Barista', 'Prepare coffee and other drinks to our standard recipes, serve customers warmly and keep the bar clean.', 'High school or vocational school graduate
No experience needed; full training provided
Friendly and energetic
Willing to work weekends in shifts', 'Full-time', 'Onsite', 'Yogyakarta', 2750000, 3500000, 1, 0, NULL, 1, CURDATE() + INTERVAL 13 DAY, 'closed', NOW() - INTERVAL 11 DAY),
(21, 4, 8, 9, 'Front Office Staff', 'Welcome guests, handle check-in and check-out, answer questions and manage reservations.', 'Diploma in Hospitality or similar
Good spoken English
Friendly and well organized
Fresh graduates are welcome', 'Full-time', 'Onsite', 'Yogyakarta', 3250000, 3750000, 1, 1, 'Ramp access, accessible restroom and a buddy for the first month.', 1, CURDATE() + INTERVAL 11 DAY, 'open', NOW() - INTERVAL 42 DAY),
(22, 5, 4, 11, 'Junior Accountant', 'Record daily transactions, prepare bank reconciliations, help with monthly closing and support the senior accountant with financial reports.', 'Bachelor''s degree in Accounting
Understands basic accounting cycles and journals
Good with spreadsheets
Fresh graduates are welcome', 'Full-time', 'Onsite', 'Jakarta', 6000000, 8000000, 1, 0, NULL, 1, CURDATE() + INTERVAL 33 DAY, 'open', NOW() - INTERVAL 41 DAY),
(23, 5, 4, 11, 'Tax Staff', 'Prepare monthly and annual tax reports, maintain tax documents and keep up with changes in tax regulations.', 'Bachelor''s degree in Accounting or Taxation
Brevet A/B certificate is preferred
At least 1 year of tax experience
Thorough and organized', 'Full-time', 'Onsite', 'Jakarta', 6500000, 9000000, 0, 0, NULL, 1, CURDATE() + INTERVAL 11 DAY, 'open', NOW() - INTERVAL 25 DAY),
(24, 5, 4, 11, 'Finance Intern', 'Support the finance team with invoices, expense checks and data input while learning real-world accounting work.', 'Final-year student or fresh graduate in Accounting or Finance
Comfortable with spreadsheets
Honest and careful with numbers
6-month internship with allowance', 'Internship', 'Onsite', 'Jakarta', 2000000, 3000000, 1, 0, NULL, 0, CURDATE() + INTERVAL 25 DAY, 'open', NOW() - INTERVAL 9 DAY),
(25, 5, 4, 10, 'Financial Analyst', 'Build budgets and forecasts, analyze business performance and give management clear financial recommendations.', 'At least 2 years of experience in financial analysis
Strong financial modeling skills
Clear presentation skills
CFA or similar is a plus', 'Full-time', 'Hybrid', 'Jakarta', 10000000, 14000000, 0, 0, NULL, 1, CURDATE() + INTERVAL 14 DAY, 'open', NOW() - INTERVAL 50 DAY),
(26, 5, 2, 10, 'Data Analyst', 'Turn sales and operations data into dashboards and recommendations for management. Clean data, run analyses and present findings in plain language.', 'At least 1 year of experience in data analysis
Strong SQL and spreadsheet skills
Experience with a BI or visualization tool
Clear communicator', 'Full-time', 'Hybrid', 'Jakarta', 9000000, 13000000, 0, 1, 'Screen reader friendly tools and flexible hours.', 1, CURDATE() + INTERVAL 20 DAY, 'open', NOW() - INTERVAL 33 DAY),
(27, 5, 5, 10, 'Customer Service Officer', 'Help customers by phone, chat and email, solve their problems or pass them to the right team, and record every case in our system.', 'High school, vocational school or diploma graduate
Patient, friendly and calm under pressure
Willing to work in shifts
Fresh graduates and applicants with disabilities are encouraged to apply', 'Full-time', 'Onsite', 'Jakarta', 4750000, 6000000, 1, 0, NULL, 1, CURDATE() + INTERVAL 21 DAY, 'closed', NOW() - INTERVAL 42 DAY),
(28, 6, 10, 12, 'Production Operator', 'Run production machines safely, check product quality on the line and record production output.', 'High school or vocational school graduate
Physically fit
Willing to work in shifts
BPJS and overtime pay according to regulations', 'Contract', 'Onsite', 'Medan', 4000000, 4750000, 1, 0, NULL, 1, CURDATE() + INTERVAL 21 DAY, 'open', NOW() - INTERVAL 39 DAY),
(29, 6, 10, 12, 'Quality Control Staff', 'Inspect raw materials and finished products against standards, record results and report defects.', 'Diploma or bachelor''s degree in Engineering, Chemistry or similar
Careful and detail oriented
Basic spreadsheet skills
Fresh graduates are welcome', 'Full-time', 'Onsite', 'Medan', 4500000, 5500000, 1, 0, NULL, 1, CURDATE() + INTERVAL 32 DAY, 'open', NOW() - INTERVAL 45 DAY),
(30, 6, 10, 12, 'Maintenance Technician', 'Maintain and repair production machines, follow preventive maintenance schedules and keep repair logs.', 'Vocational school or diploma in Mechanical or Electrical Engineering
At least 1 year of maintenance experience
Can read technical drawings
Willing to work in shifts', 'Full-time', 'Onsite', 'Medan', 4750000, 6500000, 0, 0, NULL, 1, CURDATE() + INTERVAL 40 DAY, 'open', NOW() - INTERVAL 9 DAY),
(31, 6, 10, 12, 'Process Engineer', 'Improve production processes to reduce waste and cost, run trials and document standard operating procedures.', 'Bachelor''s degree in Industrial, Chemical or Mechanical Engineering
At least 2 years of manufacturing experience
Knows lean manufacturing basics
Data driven problem solver', 'Full-time', 'Onsite', 'Medan', 7250000, 9500000, 0, 1, 'Ramp access, accessible restroom and a buddy for the first month.', 1, CURDATE() + INTERVAL 41 DAY, 'open', NOW() - INTERVAL 13 DAY),
(32, 6, 6, 12, 'Warehouse Staff', 'Receive, store, pick and pack goods accurately, and keep the warehouse clean and safe.', 'High school or vocational school graduate
Physically fit for standing and lifting work
Willing to work in shifts
Safety shoes and uniform provided by the company', 'Full-time', 'Onsite', 'Medan', 3500000, 4500000, 1, 0, NULL, 1, CURDATE() + INTERVAL 39 DAY, 'open', NOW() - INTERVAL 17 DAY),
(33, 7, 9, 13, 'English Tutor', 'Teach English to junior and senior high school students in small groups, online and at our learning center.', 'Bachelor''s degree or final-year student in English Education or similar
Good spoken and written English
Patient and creative teacher
Flexible part-time schedule', 'Part-time', 'Hybrid', 'Malang', 2250000, 3250000, 1, 0, NULL, 0, CURDATE() + INTERVAL 35 DAY, 'open', NOW() - INTERVAL 43 DAY),
(34, 7, 9, 13, 'Curriculum Developer', 'Design course outlines, lesson plans and assessments for our school programs and train teachers to use them.', 'Bachelor''s degree in Education
At least 2 years of teaching or curriculum experience
Strong writing skills
Understands the national curriculum', 'Full-time', 'Hybrid', 'Malang', 5000000, 6750000, 0, 0, NULL, 1, CURDATE() + INTERVAL 10 DAY, 'open', NOW() - INTERVAL 42 DAY),
(35, 7, 9, 13, 'Teaching Assistant', 'Support lead teachers in class, prepare learning materials and help students who need extra attention.', 'Diploma or bachelor''s degree in any field
Loves working with children
Patient and responsible
Fresh graduates are welcome', 'Full-time', 'Onsite', 'Malang', 3000000, 3500000, 1, 0, NULL, 1, CURDATE() + INTERVAL 34 DAY, 'open', NOW() - INTERVAL 46 DAY),
(36, 7, 9, 14, 'Online Learning Content Creator', 'Turn lessons into short videos, slides and quizzes for our online learning platform.', 'Diploma or bachelor''s degree in any field
Basic video editing and slide design skills
Explains things simply
Fresh graduates are welcome', 'Full-time', 'Remote', 'Malang', 3500000, 5000000, 1, 1, 'Fully remote; company provides laptop and headset; flexible break times.', 1, CURDATE() + INTERVAL 19 DAY, 'open', NOW() - INTERVAL 23 DAY),
(37, 7, 9, 13, 'English Tutor', 'Teach English to junior and senior high school students in small groups, online and at our learning center.', 'Bachelor''s degree or final-year student in English Education or similar
Good spoken and written English
Patient and creative teacher
Flexible part-time schedule', 'Part-time', 'Hybrid', 'Malang', 2250000, 3250000, 1, 1, 'Screen reader friendly tools and flexible hours.', 0, CURDATE() - INTERVAL 8 DAY, 'open', NOW() - INTERVAL 34 DAY),
(38, 7, 7, 14, 'Graphic Designer', 'Design social media posts, print materials and presentation decks that follow our brand guidelines.', 'Diploma or bachelor''s degree in Visual Communication Design or similar
Skilled in a professional design tool
Portfolio required
Fresh graduates with a strong portfolio are welcome', 'Full-time', 'Hybrid', 'Malang', 4000000, 5750000, 1, 0, NULL, 1, CURDATE() + INTERVAL 36 DAY, 'open', NOW() - INTERVAL 45 DAY),
(39, 8, 5, 16, 'Customer Service Officer', 'Help customers by phone, chat and email, solve their problems or pass them to the right team, and record every case in our system.', 'High school, vocational school or diploma graduate
Patient, friendly and calm under pressure
Willing to work in shifts
Fresh graduates and applicants with disabilities are encouraged to apply', 'Full-time', 'Onsite', 'Semarang', 3500000, 4500000, 1, 0, NULL, 1, CURDATE() + INTERVAL 25 DAY, 'open', NOW() - INTERVAL 27 DAY),
(40, 8, 5, 15, 'Call Center Agent', 'Answer customer calls from home with company-provided equipment. Full training is given in the first two weeks.', 'Stable internet connection at home
Clear spoken Indonesian
Willing to work in shifts
Applicants with physical disabilities are encouraged to apply', 'Full-time', 'Remote', 'Semarang', 3500000, 4250000, 1, 0, NULL, 1, CURDATE() + INTERVAL 12 DAY, 'open', NOW() - INTERVAL 2 DAY),
(41, 8, 5, 15, 'Customer Success Associate', 'Onboard new business clients, train them to use our product and make sure they renew. Be the voice of the customer inside the company.', 'At least 1 year of experience in customer service or account management
Good presentation skills
Good English
Problem solver', 'Full-time', 'Hybrid', 'Semarang', 4500000, 6000000, 0, 0, NULL, 1, CURDATE() + INTERVAL 20 DAY, 'open', NOW() - INTERVAL 35 DAY),
(42, 8, 8, 15, 'Store Supervisor', 'Lead the store team, manage stock and daily sales reports, and make sure every customer gets great service.', 'At least 2 years of retail or F&B experience, including 1 year as a team leader
Good with numbers and reports
Strong leadership
Willing to work in shifts', 'Full-time', 'Onsite', 'Semarang', 4500000, 5750000, 0, 0, NULL, 1, CURDATE() + INTERVAL 15 DAY, 'open', NOW() - INTERVAL 21 DAY),
(43, 8, 3, 15, 'Sales Executive', 'Find and close new business customers, keep good relationships with existing accounts, and reach monthly sales targets. Base salary plus commission.', 'At least 1 year of B2B sales experience
Confident speaker and negotiator
Has a driving license (SIM A or C)
Commission on top of the salary range shown', 'Full-time', 'Onsite', 'Semarang', 3750000, 5250000, 0, 0, NULL, 1, CURDATE() + INTERVAL 11 DAY, 'open', NOW() - INTERVAL 37 DAY),
(44, 8, 1, 16, 'Administrative Assistant', 'Support daily office operations: manage schedules, prepare documents and simple reports, handle incoming calls and emails, and keep physical and digital files organized.', 'Diploma or bachelor''s degree in any field
Comfortable with spreadsheets and word processors
Organized, detail oriented and clear in writing
Fresh graduates are welcome', 'Full-time', 'Onsite', 'Semarang', 3500000, 4500000, 1, 0, NULL, 1, CURDATE() + INTERVAL 45 DAY, 'open', NOW() - INTERVAL 26 DAY),
(45, 8, 5, 15, 'Customer Service Officer', 'Help customers by phone, chat and email, solve their problems or pass them to the right team, and record every case in our system.', 'High school, vocational school or diploma graduate
Patient, friendly and calm under pressure
Willing to work in shifts
Fresh graduates and applicants with disabilities are encouraged to apply', 'Full-time', 'Onsite', 'Semarang', 3500000, 4500000, 1, 0, NULL, 1, CURDATE() + INTERVAL 30 DAY, 'closed', NOW() - INTERVAL 19 DAY),
(46, 9, 10, 17, 'Production Operator', 'Run production machines safely, check product quality on the line and record production output.', 'High school or vocational school graduate
Physically fit
Willing to work in shifts
BPJS and overtime pay according to regulations', 'Contract', 'Onsite', 'Bekasi', 5000000, 6000000, 1, 0, NULL, 1, CURDATE() + INTERVAL 21 DAY, 'open', NOW() - INTERVAL 10 DAY),
(47, 9, 10, 17, 'Quality Control Staff', 'Inspect raw materials and finished products against standards, record results and report defects.', 'Diploma or bachelor''s degree in Engineering, Chemistry or similar
Careful and detail oriented
Basic spreadsheet skills
Fresh graduates are welcome', 'Full-time', 'Onsite', 'Bekasi', 5500000, 7000000, 1, 0, NULL, 1, CURDATE() + INTERVAL 37 DAY, 'open', NOW() - INTERVAL 42 DAY),
(48, 9, 10, 17, 'Maintenance Technician', 'Maintain and repair production machines, follow preventive maintenance schedules and keep repair logs.', 'Vocational school or diploma in Mechanical or Electrical Engineering
At least 1 year of maintenance experience
Can read technical drawings
Willing to work in shifts', 'Full-time', 'Onsite', 'Bekasi', 6000000, 8000000, 0, 0, NULL, 1, CURDATE() + INTERVAL 15 DAY, 'open', NOW() - INTERVAL 40 DAY),
(49, 9, 10, 17, 'Process Engineer', 'Improve production processes to reduce waste and cost, run trials and document standard operating procedures.', 'Bachelor''s degree in Industrial, Chemical or Mechanical Engineering
At least 2 years of manufacturing experience
Knows lean manufacturing basics
Data driven problem solver', 'Full-time', 'Onsite', 'Bekasi', 9000000, 12000000, 0, 0, NULL, 1, CURDATE() + INTERVAL 16 DAY, 'open', NOW() - INTERVAL 50 DAY),
(50, 9, 10, 17, 'Production Operator', 'Run production machines safely, check product quality on the line and record production output.', 'High school or vocational school graduate
Physically fit
Willing to work in shifts
BPJS and overtime pay according to regulations', 'Contract', 'Onsite', 'Bekasi', 5000000, 6000000, 1, 0, NULL, 1, CURDATE() - INTERVAL 4 DAY, 'open', NOW() - INTERVAL 37 DAY),
(51, 10, 7, 18, 'Graphic Designer', 'Design social media posts, print materials and presentation decks that follow our brand guidelines.', 'Diploma or bachelor''s degree in Visual Communication Design or similar
Skilled in a professional design tool
Portfolio required
Fresh graduates with a strong portfolio are welcome', 'Full-time', 'Hybrid', 'Denpasar', 4750000, 6750000, 1, 0, NULL, 1, CURDATE() + INTERVAL 34 DAY, 'open', NOW() - INTERVAL 8 DAY),
(52, 10, 7, 18, 'UI/UX Designer', 'Research user needs, design wireframes and high-fidelity screens for web and mobile, and test designs with real users.', 'At least 2 years of UI/UX experience
Portfolio with case studies
Skilled in a modern design and prototyping tool
Understands basic HTML and CSS limits', 'Full-time', 'Remote', 'Denpasar', 6750000, 10250000, 0, 1, 'Fully remote; company provides laptop and headset; flexible break times.', 1, CURDATE() + INTERVAL 31 DAY, 'open', NOW() - INTERVAL 21 DAY),
(53, 10, 7, 18, 'Video Editor', 'Edit short videos for social media and YouTube from raw footage and a brief. Work remotely on a project basis.', 'Skilled in a professional video editing tool
Portfolio of short-form videos
Meets deadlines reliably
Paid per project; range shown is the usual monthly total', 'Freelance', 'Remote', 'Denpasar', 3500000, 5000000, 1, 0, NULL, 0, CURDATE() + INTERVAL 36 DAY, 'open', NOW() - INTERVAL 38 DAY),
(54, 10, 7, 18, 'Design Intern', 'Help the design team with layouts, mockups and asset preparation while learning from senior designers.', 'Final-year student or fresh graduate in design
Basic skills in a design tool
Portfolio of campus projects
3 to 6 month internship with allowance', 'Internship', 'Onsite', 'Denpasar', 1750000, 2500000, 1, 0, NULL, 0, CURDATE() + INTERVAL 44 DAY, 'open', NOW() - INTERVAL 36 DAY),
(55, 10, 3, 18, 'Social Media Specialist', 'Plan and publish content across our social media channels, reply to comments and messages, and report monthly performance with ideas to improve.', 'Diploma or bachelor''s degree in communication, marketing or similar
Good writing in Indonesian and English
Basic design or video editing skills
Fresh graduates with an active portfolio are welcome', 'Full-time', 'Hybrid', 'Denpasar', 4750000, 6500000, 1, 1, 'Wheelchair-accessible office and restroom.', 1, CURDATE() + INTERVAL 32 DAY, 'open', NOW() - INTERVAL 33 DAY),
(56, 11, 10, 19, 'Quality Control Staff', 'Inspect raw materials and finished products against standards, record results and report defects.', 'Diploma or bachelor''s degree in Engineering, Chemistry or similar
Careful and detail oriented
Basic spreadsheet skills
Fresh graduates are welcome', 'Full-time', 'Onsite', 'Tangerang', 5250000, 6750000, 1, 0, NULL, 1, CURDATE() + INTERVAL 33 DAY, 'open', NOW() - INTERVAL 33 DAY),
(57, 11, 10, 20, 'Production Operator', 'Run production machines safely, check product quality on the line and record production output.', 'High school or vocational school graduate
Physically fit
Willing to work in shifts
BPJS and overtime pay according to regulations', 'Contract', 'Onsite', 'Tangerang', 4750000, 5750000, 1, 0, NULL, 1, CURDATE() + INTERVAL 27 DAY, 'open', NOW() - INTERVAL 43 DAY),
(58, 11, 10, 19, 'Process Engineer', 'Improve production processes to reduce waste and cost, run trials and document standard operating procedures.', 'Bachelor''s degree in Industrial, Chemical or Mechanical Engineering
At least 2 years of manufacturing experience
Knows lean manufacturing basics
Data driven problem solver', 'Full-time', 'Onsite', 'Tangerang', 8500000, 11500000, 0, 0, NULL, 1, CURDATE() + INTERVAL 17 DAY, 'open', NOW() - INTERVAL 28 DAY),
(59, 11, 4, 19, 'Junior Accountant', 'Record daily transactions, prepare bank reconciliations, help with monthly closing and support the senior accountant with financial reports.', 'Bachelor''s degree in Accounting
Understands basic accounting cycles and journals
Good with spreadsheets
Fresh graduates are welcome', 'Full-time', 'Onsite', 'Tangerang', 5750000, 7500000, 1, 0, NULL, 1, CURDATE() + INTERVAL 11 DAY, 'open', NOW() - INTERVAL 3 DAY),
(60, 11, 1, 20, 'Data Entry Officer', 'Input and verify customer and transaction data in our internal system, fix inconsistencies, and prepare weekly data summaries for the operations team.', 'High school, vocational school or diploma graduate
Typing speed of at least 40 words per minute
Careful and consistent with repetitive work
12-month contract with a chance of extension', 'Contract', 'Onsite', 'Tangerang', 4250000, 5250000, 1, 0, NULL, 1, CURDATE() - INTERVAL 5 DAY, 'open', NOW() - INTERVAL 34 DAY),
(61, 12, 6, 22, 'Delivery Coordinator', 'Plan daily delivery routes, assign drivers and solve delivery problems quickly.', 'At least 1 year of experience in logistics
Knows the city roads well
Calm problem solver
Has a driving license (SIM A)', 'Full-time', 'Onsite', 'Jakarta', 5500000, 7000000, 0, 0, NULL, 1, CURDATE() + INTERVAL 28 DAY, 'open', NOW() - INTERVAL 50 DAY),
(62, 12, 6, 21, 'Warehouse Staff', 'Receive, store, pick and pack goods accurately, and keep the warehouse clean and safe.', 'High school or vocational school graduate
Physically fit for standing and lifting work
Willing to work in shifts
Safety shoes and uniform provided by the company', 'Full-time', 'Onsite', 'Jakarta', 4500000, 5500000, 1, 0, NULL, 1, CURDATE() + INTERVAL 25 DAY, 'open', NOW() - INTERVAL 37 DAY),
(63, 12, 6, 21, 'Logistics Admin', 'Prepare shipping documents, update delivery status in the system and coordinate with drivers and the warehouse team.', 'Diploma or bachelor''s degree in any field
Comfortable with spreadsheets
Good communication by phone and chat
Fresh graduates are welcome', 'Full-time', 'Onsite', 'Jakarta', 5000000, 6500000, 1, 0, NULL, 1, CURDATE() + INTERVAL 44 DAY, 'open', NOW() - INTERVAL 38 DAY),
(64, 12, 6, 22, 'Supply Chain Analyst', 'Analyze stock levels, delivery times and costs, and propose improvements to make our supply chain faster and cheaper.', 'Bachelor''s degree in Industrial Engineering or similar
At least 1 year of experience in supply chain or operations
Strong spreadsheet skills
Analytical and structured', 'Full-time', 'Hybrid', 'Jakarta', 8000000, 11000000, 0, 1, 'Wheelchair-accessible office and restroom.', 1, CURDATE() + INTERVAL 15 DAY, 'open', NOW() - INTERVAL 49 DAY),
(65, 12, 5, 22, 'Call Center Agent', 'Answer customer calls from home with company-provided equipment. Full training is given in the first two weeks.', 'Stable internet connection at home
Clear spoken Indonesian
Willing to work in shifts
Applicants with physical disabilities are encouraged to apply', 'Full-time', 'Remote', 'Jakarta', 4500000, 5500000, 1, 1, 'Fully remote; company provides laptop and headset; flexible break times.', 1, CURDATE() - INTERVAL 4 DAY, 'open', NOW() - INTERVAL 48 DAY),
(66, 13, 3, 23, 'Social Media Specialist', 'Plan and publish content across our social media channels, reply to comments and messages, and report monthly performance with ideas to improve.', 'Diploma or bachelor''s degree in communication, marketing or similar
Good writing in Indonesian and English
Basic design or video editing skills
Fresh graduates with an active portfolio are welcome', 'Full-time', 'Hybrid', 'Yogyakarta', 3750000, 5250000, 1, 0, NULL, 1, CURDATE() + INTERVAL 41 DAY, 'open', NOW() - INTERVAL 42 DAY),
(67, 13, 3, 23, 'Digital Marketing Intern', 'Assist the marketing team with campaign research, content calendars, ads reporting and competitor monitoring.', 'Final-year student or fresh graduate
Interested in digital marketing
Comfortable with spreadsheets
3 to 6 month internship with allowance and certificate', 'Internship', 'Hybrid', 'Yogyakarta', 1250000, 2250000, 1, 0, NULL, 0, CURDATE() + INTERVAL 26 DAY, 'open', NOW() - INTERVAL 41 DAY),
(68, 13, 3, 23, 'Content Writer', 'Write blog articles, product descriptions and newsletters for our clients. Work from anywhere with clear briefs and deadlines.', 'Excellent Indonesian writing; English is a plus
Able to research topics independently
Portfolio of at least 3 writing samples
Paid per project; range shown is the usual monthly total', 'Freelance', 'Remote', 'Yogyakarta', 2500000, 4250000, 1, 0, NULL, 0, CURDATE() + INTERVAL 12 DAY, 'open', NOW() - INTERVAL 33 DAY),
(69, 13, 3, 23, 'Sales Executive', 'Find and close new business customers, keep good relationships with existing accounts, and reach monthly sales targets. Base salary plus commission.', 'At least 1 year of B2B sales experience
Confident speaker and negotiator
Has a driving license (SIM A or C)
Commission on top of the salary range shown', 'Full-time', 'Onsite', 'Yogyakarta', 3500000, 5000000, 0, 0, NULL, 1, CURDATE() - INTERVAL 3 DAY, 'open', NOW() - INTERVAL 34 DAY),
(70, 13, 7, 23, 'Video Editor', 'Edit short videos for social media and YouTube from raw footage and a brief. Work remotely on a project basis.', 'Skilled in a professional video editing tool
Portfolio of short-form videos
Meets deadlines reliably
Paid per project; range shown is the usual monthly total', 'Freelance', 'Remote', 'Yogyakarta', 3500000, 5000000, 1, 0, NULL, 0, CURDATE() + INTERVAL 30 DAY, 'open', NOW() - INTERVAL 12 DAY),
(71, 13, 2, 23, 'Junior Web Developer', 'Build and maintain web features with PHP, MySQL and JavaScript together with senior developers. You will fix bugs, write clean code and learn our code review process.', 'Bachelor''s degree in Computer Science, Information Systems or similar
Understands HTML, CSS, JavaScript and basic PHP
Knows basic SQL and Git
Portfolio or campus projects are a plus
Fresh graduates are welcome', 'Full-time', 'Hybrid', 'Yogyakarta', 5000000, 7000000, 1, 0, NULL, 1, CURDATE() + INTERVAL 30 DAY, 'open', NOW() - INTERVAL 44 DAY),
(72, 14, 5, 24, 'Customer Service Officer', 'Help customers by phone, chat and email, solve their problems or pass them to the right team, and record every case in our system.', 'High school, vocational school or diploma graduate
Patient, friendly and calm under pressure
Willing to work in shifts
Fresh graduates and applicants with disabilities are encouraged to apply', 'Full-time', 'Onsite', 'Bandung', 4000000, 5000000, 1, 1, 'Wheelchair-accessible office and restroom.', 1, CURDATE() + INTERVAL 23 DAY, 'open', NOW() - INTERVAL 13 DAY),
(73, 14, 5, 24, 'Call Center Agent', 'Answer customer calls from home with company-provided equipment. Full training is given in the first two weeks.', 'Stable internet connection at home
Clear spoken Indonesian
Willing to work in shifts
Applicants with physical disabilities are encouraged to apply', 'Full-time', 'Remote', 'Bandung', 3750000, 4750000, 1, 1, 'Fully remote; company provides laptop and headset; flexible break times.', 1, CURDATE() + INTERVAL 12 DAY, 'open', NOW() - INTERVAL 21 DAY),
(74, 14, 5, 24, 'Customer Success Associate', 'Onboard new business clients, train them to use our product and make sure they renew. Be the voice of the customer inside the company.', 'At least 1 year of experience in customer service or account management
Good presentation skills
Good English
Problem solver', 'Full-time', 'Hybrid', 'Bandung', 5000000, 6750000, 0, 1, 'Remote setup provided; flexible break times.', 1, CURDATE() + INTERVAL 43 DAY, 'open', NOW() - INTERVAL 6 DAY),
(75, 14, 5, 25, 'Call Center Agent', 'Answer customer calls from home with company-provided equipment. Full training is given in the first two weeks.', 'Stable internet connection at home
Clear spoken Indonesian
Willing to work in shifts
Applicants with physical disabilities are encouraged to apply', 'Full-time', 'Remote', 'Bandung', 3750000, 4750000, 1, 1, 'Fully remote; company provides laptop and headset; flexible break times.', 1, CURDATE() + INTERVAL 25 DAY, 'open', NOW() - INTERVAL 2 DAY),
(76, 14, 5, 25, 'Customer Service Officer', 'Help customers by phone, chat and email, solve their problems or pass them to the right team, and record every case in our system.', 'High school, vocational school or diploma graduate
Patient, friendly and calm under pressure
Willing to work in shifts
Fresh graduates and applicants with disabilities are encouraged to apply', 'Full-time', 'Onsite', 'Bandung', 4000000, 5000000, 1, 1, 'Remote setup provided; flexible break times.', 1, CURDATE() + INTERVAL 38 DAY, 'open', NOW() - INTERVAL 36 DAY),
(77, 14, 1, 25, 'Administrative Assistant', 'Support daily office operations: manage schedules, prepare documents and simple reports, handle incoming calls and emails, and keep physical and digital files organized.', 'Diploma or bachelor''s degree in any field
Comfortable with spreadsheets and word processors
Organized, detail oriented and clear in writing
Fresh graduates are welcome', 'Full-time', 'Onsite', 'Bandung', 4000000, 5000000, 1, 1, 'Screen reader friendly tools and flexible hours.', 1, CURDATE() + INTERVAL 10 DAY, 'open', NOW() - INTERVAL 30 DAY),
(78, 15, 1, 26, 'Administrative Assistant', 'Support daily office operations: manage schedules, prepare documents and simple reports, handle incoming calls and emails, and keep physical and digital files organized.', 'Diploma or bachelor''s degree in any field
Comfortable with spreadsheets and word processors
Organized, detail oriented and clear in writing
Fresh graduates are welcome', 'Full-time', 'Onsite', 'Jakarta', 4750000, 6000000, 1, 0, NULL, 0, CURDATE() + INTERVAL 39 DAY, 'open', NOW() - INTERVAL 6 DAY),
(79, 15, 3, 26, 'Sales Executive', 'Find and close new business customers, keep good relationships with existing accounts, and reach monthly sales targets. Base salary plus commission.', 'At least 1 year of B2B sales experience
Confident speaker and negotiator
Has a driving license (SIM A or C)
Commission on top of the salary range shown', 'Full-time', 'Onsite', 'Jakarta', 5000000, 7000000, 0, 0, NULL, 0, CURDATE() + INTERVAL 13 DAY, 'open', NOW() - INTERVAL 4 DAY),
(80, 15, 1, 26, 'Data Entry Officer', 'Input and verify customer and transaction data in our internal system, fix inconsistencies, and prepare weekly data summaries for the operations team.', 'High school, vocational school or diploma graduate
Typing speed of at least 40 words per minute
Careful and consistent with repetitive work
12-month contract with a chance of extension', 'Contract', 'Onsite', 'Jakarta', 4500000, 5500000, 1, 0, NULL, 0, CURDATE() + INTERVAL 29 DAY, 'open', NOW() - INTERVAL 3 DAY);

-- Applications
INSERT INTO `applications` (application_id, job_id, user_id, cover_note, status, applied_at, responded_at) VALUES
(1, 4, 27, 'I enjoy finding bugs and writing clear reports. My final project included a full test plan.', 'Interview', NOW() - INTERVAL 300 HOUR, NOW() - INTERVAL 270 HOUR),
(2, 1, 27, 'I built a PHP and MySQL booking system for a clinic and would love to keep building web features with your team.', 'Reviewed', NOW() - INTERVAL 120 HOUR, NOW() - INTERVAL 100 HOUR),
(3, 9, 27, NULL, 'Submitted', NOW() - INTERVAL 480 HOUR, NULL),
(4, 71, 27, NULL, 'Rejected', NOW() - INTERVAL 400 HOUR, NOW() - INTERVAL 360 HOUR),
(5, 77, 27, 'Organized and detail oriented, with experience running a student association.', 'Accepted', NOW() - INTERVAL 600 HOUR, NOW() - INTERVAL 576 HOUR),
(6, 26, 27, 'I am comfortable with SQL and would like to grow into data analysis.', 'Submitted', NOW() - INTERVAL 40 HOUR, NULL),
(7, 55, 28, 'Four years of growing local brands on social media; portfolio and certificates are on my profile.', 'Interview', NOW() - INTERVAL 260 HOUR, NOW() - INTERVAL 242 HOUR),
(8, 19, 28, NULL, 'Rejected', NOW() - INTERVAL 350 HOUR, NOW() - INTERVAL 324 HOUR),
(9, 68, 28, 'Happy to take freelance writing projects alongside my main work.', 'Submitted', NOW() - INTERVAL 70 HOUR, NULL),
(10, 1, 30, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 6 HOUR, NULL),
(11, 1, 38, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 20 HOUR, NULL),
(12, 4, 46, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Submitted', NOW() - INTERVAL 30 HOUR, NULL),
(13, 2, 54, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 12 HOUR, NULL),
(14, 38, 30, NULL, 'Rejected', NOW() - INTERVAL 292 HOUR, NOW() - INTERVAL 270 HOUR),
(15, 5, 30, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 155 HOUR, NULL),
(16, 26, 30, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Reviewed', NOW() - INTERVAL 218 HOUR, NOW() - INTERVAL 32 HOUR),
(17, 71, 30, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Rejected', NOW() - INTERVAL 318 HOUR, NOW() - INTERVAL 280 HOUR),
(18, 41, 30, 'I have relevant experience and I am available for an interview at any time.', 'Rejected', NOW() - INTERVAL 489 HOUR, NOW() - INTERVAL 326 HOUR),
(19, 22, 31, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 33 HOUR, NULL),
(20, 25, 31, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 482 HOUR, NULL),
(21, 45, 32, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 84 HOUR, NULL),
(22, 66, 32, NULL, 'Rejected', NOW() - INTERVAL 471 HOUR, NOW() - INTERVAL 444 HOUR),
(23, 41, 32, NULL, 'Submitted', NOW() - INTERVAL 719 HOUR, NULL),
(24, 38, 33, 'I have relevant experience and I am available for an interview at any time.', 'Accepted', NOW() - INTERVAL 674 HOUR, NOW() - INTERVAL 638 HOUR),
(25, 70, 33, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Rejected', NOW() - INTERVAL 232 HOUR, NOW() - INTERVAL 197 HOUR),
(26, 49, 34, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Rejected', NOW() - INTERVAL 230 HOUR, NOW() - INTERVAL 164 HOUR),
(27, 48, 34, 'I have relevant experience and I am available for an interview at any time.', 'Reviewed', NOW() - INTERVAL 529 HOUR, NOW() - INTERVAL 497 HOUR),
(28, 69, 34, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Rejected', NOW() - INTERVAL 206 HOUR, NOW() - INTERVAL 126 HOUR),
(29, 29, 34, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Submitted', NOW() - INTERVAL 91 HOUR, NULL),
(30, 57, 34, 'I have relevant experience and I am available for an interview at any time.', 'Reviewed', NOW() - INTERVAL 567 HOUR, NOW() - INTERVAL 406 HOUR),
(31, 9, 34, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Submitted', NOW() - INTERVAL 430 HOUR, NULL),
(32, 61, 34, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Reviewed', NOW() - INTERVAL 286 HOUR, NOW() - INTERVAL 42 HOUR),
(33, 35, 35, 'I have relevant experience and I am available for an interview at any time.', 'Reviewed', NOW() - INTERVAL 843 HOUR, NOW() - INTERVAL 826 HOUR),
(34, 34, 35, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Reviewed', NOW() - INTERVAL 736 HOUR, NOW() - INTERVAL 655 HOUR),
(35, 65, 35, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Rejected', NOW() - INTERVAL 733 HOUR, NOW() - INTERVAL 501 HOUR),
(36, 33, 35, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 41 HOUR, NULL),
(37, 74, 36, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Reviewed', NOW() - INTERVAL 37 HOUR, NOW() - INTERVAL 20 HOUR),
(38, 42, 36, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 309 HOUR, NULL),
(39, 39, 36, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Submitted', NOW() - INTERVAL 543 HOUR, NULL),
(40, 20, 36, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Reviewed', NOW() - INTERVAL 164 HOUR, NOW() - INTERVAL 92 HOUR),
(41, 30, 37, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 25 HOUR, NULL),
(42, 47, 37, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Accepted', NOW() - INTERVAL 887 HOUR, NOW() - INTERVAL 839 HOUR),
(43, 59, 37, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 18 HOUR, NULL),
(44, 5, 38, NULL, 'Reviewed', NOW() - INTERVAL 245 HOUR, NOW() - INTERVAL 162 HOUR),
(45, 4, 38, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Accepted', NOW() - INTERVAL 426 HOUR, NOW() - INTERVAL 398 HOUR),
(46, 44, 39, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 251 HOUR, NULL),
(47, 25, 39, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 227 HOUR, NULL),
(48, 40, 39, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Submitted', NOW() - INTERVAL 8 HOUR, NULL),
(49, 18, 39, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Rejected', NOW() - INTERVAL 572 HOUR, NOW() - INTERVAL 490 HOUR),
(50, 74, 40, 'I have relevant experience and I am available for an interview at any time.', 'Reviewed', NOW() - INTERVAL 121 HOUR, NOW() - INTERVAL 69 HOUR),
(51, 43, 40, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Submitted', NOW() - INTERVAL 699 HOUR, NULL),
(52, 40, 40, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 31 HOUR, NULL),
(53, 45, 40, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 364 HOUR, NULL),
(54, 66, 40, NULL, 'Rejected', NOW() - INTERVAL 265 HOUR, NOW() - INTERVAL 233 HOUR),
(55, 67, 40, 'I have relevant experience and I am available for an interview at any time.', 'Interview', NOW() - INTERVAL 199 HOUR, NOW() - INTERVAL 115 HOUR),
(56, 7, 41, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Submitted', NOW() - INTERVAL 6 HOUR, NULL),
(57, 52, 41, 'I have relevant experience and I am available for an interview at any time.', 'Reviewed', NOW() - INTERVAL 153 HOUR, NOW() - INTERVAL 108 HOUR),
(58, 28, 42, NULL, 'Submitted', NOW() - INTERVAL 625 HOUR, NULL),
(59, 61, 42, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 885 HOUR, NULL),
(60, 76, 42, NULL, 'Reviewed', NOW() - INTERVAL 723 HOUR, NOW() - INTERVAL 714 HOUR),
(61, 10, 42, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 475 HOUR, NULL),
(62, 63, 42, NULL, 'Reviewed', NOW() - INTERVAL 625 HOUR, NOW() - INTERVAL 296 HOUR),
(63, 33, 43, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Reviewed', NOW() - INTERVAL 112 HOUR, NOW() - INTERVAL 22 HOUR),
(64, 37, 43, NULL, 'Rejected', NOW() - INTERVAL 730 HOUR, NOW() - INTERVAL 686 HOUR),
(65, 35, 43, 'I have relevant experience and I am available for an interview at any time.', 'Rejected', NOW() - INTERVAL 833 HOUR, NOW() - INTERVAL 810 HOUR),
(66, 34, 43, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Reviewed', NOW() - INTERVAL 97 HOUR, NOW() - INTERVAL 38 HOUR),
(67, 18, 44, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Rejected', NOW() - INTERVAL 552 HOUR, NOW() - INTERVAL 517 HOUR),
(68, 16, 44, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Rejected', NOW() - INTERVAL 651 HOUR, NOW() - INTERVAL 578 HOUR),
(69, 65, 44, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 1108 HOUR, NULL),
(70, 39, 44, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Submitted', NOW() - INTERVAL 245 HOUR, NULL),
(71, 46, 45, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Reviewed', NOW() - INTERVAL 131 HOUR, NOW() - INTERVAL 58 HOUR),
(72, 28, 45, NULL, 'Reviewed', NOW() - INTERVAL 240 HOUR, NOW() - INTERVAL 86 HOUR),
(73, 56, 45, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Submitted', NOW() - INTERVAL 363 HOUR, NULL),
(74, 58, 45, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 311 HOUR, NULL),
(75, 62, 45, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 11 HOUR, NULL),
(76, 57, 45, NULL, 'Reviewed', NOW() - INTERVAL 600 HOUR, NOW() - INTERVAL 268 HOUR),
(77, 3, 46, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Rejected', NOW() - INTERVAL 406 HOUR, NOW() - INTERVAL 360 HOUR),
(78, 5, 46, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Submitted', NOW() - INTERVAL 381 HOUR, NULL),
(79, 2, 46, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 8 HOUR, NULL),
(80, 12, 47, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Submitted', NOW() - INTERVAL 496 HOUR, NULL),
(81, 60, 47, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 515 HOUR, NULL),
(82, 24, 47, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Submitted', NOW() - INTERVAL 46 HOUR, NULL),
(83, 76, 48, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Accepted', NOW() - INTERVAL 599 HOUR, NOW() - INTERVAL 523 HOUR),
(84, 40, 48, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 9 HOUR, NULL),
(85, 68, 48, NULL, 'Reviewed', NOW() - INTERVAL 86 HOUR, NOW() - INTERVAL 42 HOUR),
(86, 67, 48, NULL, 'Rejected', NOW() - INTERVAL 614 HOUR, NOW() - INTERVAL 536 HOUR),
(87, 26, 48, NULL, 'Submitted', NOW() - INTERVAL 628 HOUR, NULL),
(88, 72, 48, NULL, 'Reviewed', NOW() - INTERVAL 25 HOUR, NOW() - INTERVAL 3 HOUR),
(89, 74, 48, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 16 HOUR, NULL),
(90, 70, 49, 'I have relevant experience and I am available for an interview at any time.', 'Reviewed', NOW() - INTERVAL 102 HOUR, NOW() - INTERVAL 19 HOUR),
(91, 51, 49, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Rejected', NOW() - INTERVAL 96 HOUR, NOW() - INTERVAL 59 HOUR),
(92, 32, 50, NULL, 'Submitted', NOW() - INTERVAL 27 HOUR, NULL),
(93, 50, 50, NULL, 'Rejected', NOW() - INTERVAL 318 HOUR, NOW() - INTERVAL 262 HOUR),
(94, 28, 50, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Reviewed', NOW() - INTERVAL 782 HOUR, NOW() - INTERVAL 400 HOUR),
(95, 25, 50, NULL, 'Submitted', NOW() - INTERVAL 1025 HOUR, NULL),
(96, 58, 50, NULL, 'Reviewed', NOW() - INTERVAL 333 HOUR, NOW() - INTERVAL 181 HOUR),
(97, 35, 51, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Rejected', NOW() - INTERVAL 1077 HOUR, NOW() - INTERVAL 1041 HOUR),
(98, 66, 51, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Rejected', NOW() - INTERVAL 243 HOUR, NOW() - INTERVAL 202 HOUR),
(99, 34, 51, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Rejected', NOW() - INTERVAL 639 HOUR, NOW() - INTERVAL 628 HOUR),
(100, 36, 51, 'I have relevant experience and I am available for an interview at any time.', 'Reviewed', NOW() - INTERVAL 314 HOUR, NOW() - INTERVAL 270 HOUR),
(101, 44, 52, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 213 HOUR, NULL),
(102, 75, 52, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Submitted', NOW() - INTERVAL 10 HOUR, NULL),
(103, 6, 52, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Rejected', NOW() - INTERVAL 131 HOUR, NOW() - INTERVAL 95 HOUR),
(104, 51, 52, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Reviewed', NOW() - INTERVAL 150 HOUR, NOW() - INTERVAL 62 HOUR),
(105, 31, 53, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 300 HOUR, NULL),
(106, 29, 53, NULL, 'Reviewed', NOW() - INTERVAL 939 HOUR, NOW() - INTERVAL 683 HOUR),
(107, 48, 53, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Rejected', NOW() - INTERVAL 827 HOUR, NOW() - INTERVAL 762 HOUR),
(108, 57, 53, NULL, 'Submitted', NOW() - INTERVAL 976 HOUR, NULL),
(109, 28, 53, NULL, 'Submitted', NOW() - INTERVAL 836 HOUR, NULL),
(110, 49, 53, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Reviewed', NOW() - INTERVAL 693 HOUR, NOW() - INTERVAL 657 HOUR),
(111, 5, 54, NULL, 'Reviewed', NOW() - INTERVAL 756 HOUR, NOW() - INTERVAL 700 HOUR),
(112, 33, 54, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Reviewed', NOW() - INTERVAL 969 HOUR, NOW() - INTERVAL 920 HOUR),
(113, 22, 55, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 496 HOUR, NULL),
(114, 12, 55, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Submitted', NOW() - INTERVAL 467 HOUR, NULL),
(115, 25, 55, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Submitted', NOW() - INTERVAL 48 HOUR, NULL),
(116, 6, 55, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Rejected', NOW() - INTERVAL 750 HOUR, NOW() - INTERVAL 739 HOUR),
(117, 24, 55, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Submitted', NOW() - INTERVAL 40 HOUR, NULL),
(118, 27, 56, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Submitted', NOW() - INTERVAL 163 HOUR, NULL),
(119, 66, 56, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Rejected', NOW() - INTERVAL 646 HOUR, NOW() - INTERVAL 629 HOUR),
(120, 40, 56, NULL, 'Submitted', NOW() - INTERVAL 12 HOUR, NULL),
(121, 75, 56, NULL, 'Submitted', NOW() - INTERVAL 26 HOUR, NULL),
(122, 69, 56, NULL, 'Reviewed', NOW() - INTERVAL 326 HOUR, NOW() - INTERVAL 274 HOUR),
(123, 76, 56, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Reviewed', NOW() - INTERVAL 600 HOUR, NOW() - INTERVAL 568 HOUR),
(124, 38, 57, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Rejected', NOW() - INTERVAL 543 HOUR, NOW() - INTERVAL 454 HOUR),
(125, 22, 57, 'I have relevant experience and I am available for an interview at any time.', 'Reviewed', NOW() - INTERVAL 228 HOUR, NOW() - INTERVAL 20 HOUR),
(126, 54, 57, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Reviewed', NOW() - INTERVAL 784 HOUR, NOW() - INTERVAL 775 HOUR),
(127, 32, 58, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Submitted', NOW() - INTERVAL 83 HOUR, NULL),
(128, 25, 58, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 911 HOUR, NULL),
(129, 57, 58, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Rejected', NOW() - INTERVAL 361 HOUR, NOW() - INTERVAL 309 HOUR),
(130, 46, 58, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Submitted', NOW() - INTERVAL 53 HOUR, NULL),
(131, 33, 59, 'I have relevant experience and I am available for an interview at any time.', 'Rejected', NOW() - INTERVAL 635 HOUR, NOW() - INTERVAL 566 HOUR),
(132, 35, 59, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Reviewed', NOW() - INTERVAL 223 HOUR, NOW() - INTERVAL 199 HOUR),
(133, 36, 59, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Rejected', NOW() - INTERVAL 263 HOUR, NOW() - INTERVAL 254 HOUR),
(134, 77, 59, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Rejected', NOW() - INTERVAL 134 HOUR, NOW() - INTERVAL 74 HOUR),
(135, 41, 60, NULL, 'Reviewed', NOW() - INTERVAL 499 HOUR, NOW() - INTERVAL 223 HOUR),
(136, 20, 60, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Interview', NOW() - INTERVAL 56 HOUR, NOW() - INTERVAL 28 HOUR),
(137, 75, 60, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 32 HOUR, NULL),
(138, 72, 60, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Rejected', NOW() - INTERVAL 233 HOUR, NOW() - INTERVAL 193 HOUR),
(139, 74, 60, NULL, 'Reviewed', NOW() - INTERVAL 90 HOUR, NOW() - INTERVAL 61 HOUR),
(140, 48, 61, NULL, 'Accepted', NOW() - INTERVAL 862 HOUR, NOW() - INTERVAL 845 HOUR),
(141, 50, 61, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Reviewed', NOW() - INTERVAL 810 HOUR, NOW() - INTERVAL 763 HOUR),
(142, 49, 61, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Rejected', NOW() - INTERVAL 1075 HOUR, NOW() - INTERVAL 993 HOUR),
(143, 34, 61, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Rejected', NOW() - INTERVAL 248 HOUR, NOW() - INTERVAL 159 HOUR),
(144, 47, 61, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 231 HOUR, NULL),
(145, 26, 62, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Submitted', NOW() - INTERVAL 480 HOUR, NULL),
(146, 5, 62, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Accepted', NOW() - INTERVAL 430 HOUR, NOW() - INTERVAL 403 HOUR),
(147, 71, 62, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Reviewed', NOW() - INTERVAL 945 HOUR, NOW() - INTERVAL 865 HOUR),
(148, 4, 62, NULL, 'Rejected', NOW() - INTERVAL 660 HOUR, NOW() - INTERVAL 599 HOUR),
(149, 60, 63, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 608 HOUR, NULL),
(150, 6, 63, NULL, 'Rejected', NOW() - INTERVAL 162 HOUR, NOW() - INTERVAL 125 HOUR),
(151, 12, 63, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 396 HOUR, NULL),
(152, 75, 63, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Submitted', NOW() - INTERVAL 26 HOUR, NULL),
(153, 59, 63, 'I have relevant experience and I am available for an interview at any time.', 'Submitted', NOW() - INTERVAL 26 HOUR, NULL),
(154, 65, 64, NULL, 'Submitted', NOW() - INTERVAL 100 HOUR, NULL),
(155, 55, 64, NULL, 'Rejected', NOW() - INTERVAL 388 HOUR, NOW() - INTERVAL 364 HOUR),
(156, 69, 64, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Rejected', NOW() - INTERVAL 170 HOUR, NOW() - INTERVAL 130 HOUR),
(157, 52, 65, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Rejected', NOW() - INTERVAL 369 HOUR, NOW() - INTERVAL 345 HOUR),
(158, 7, 65, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Submitted', NOW() - INTERVAL 10 HOUR, NULL),
(159, 57, 66, 'I would love to grow with your team. My profile shows my projects and organization experience.', 'Submitted', NOW() - INTERVAL 945 HOUR, NULL),
(160, 62, 66, NULL, 'Rejected', NOW() - INTERVAL 525 HOUR, NOW() - INTERVAL 288 HOUR),
(161, 9, 66, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Submitted', NOW() - INTERVAL 253 HOUR, NULL),
(162, 42, 66, NULL, 'Submitted', NOW() - INTERVAL 311 HOUR, NULL),
(163, 46, 66, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Submitted', NOW() - INTERVAL 45 HOUR, NULL),
(164, 27, 66, 'Fresh graduate here, eager to learn and contribute. I can start immediately.', 'Submitted', NOW() - INTERVAL 722 HOUR, NULL),
(165, 48, 66, 'I am very interested in this role and believe my experience fits the requirements. Thank you for considering my application.', 'Submitted', NOW() - INTERVAL 26 HOUR, NULL);

-- Application timelines (who changed the status, and when)
INSERT INTO `application_logs` (application_id, status, note, changed_by, changed_at) VALUES
(1, 'Submitted', 'Application sent.', 27, NOW() - INTERVAL 300 HOUR),
(1, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 2, NOW() - INTERVAL 270 HOUR),
(1, 'Interview', 'Online interview with the team lead next week.', 3, NOW() - INTERVAL 220 HOUR),
(2, 'Submitted', 'Application sent.', 27, NOW() - INTERVAL 120 HOUR),
(2, 'Reviewed', 'Profile looks relevant, moving to review.', 2, NOW() - INTERVAL 100 HOUR),
(3, 'Submitted', 'Application sent.', 27, NOW() - INTERVAL 480 HOUR),
(4, 'Submitted', 'Application sent.', 27, NOW() - INTERVAL 400 HOUR),
(4, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 23, NOW() - INTERVAL 360 HOUR),
(4, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 23, NOW() - INTERVAL 300 HOUR),
(5, 'Submitted', 'Application sent.', 27, NOW() - INTERVAL 600 HOUR),
(5, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 25, NOW() - INTERVAL 576 HOUR),
(5, 'Interview', 'Invited to an onsite interview.', 24, NOW() - INTERVAL 528 HOUR),
(5, 'Accepted', 'Congratulations! Our team will contact you about the offer letter.', 24, NOW() - INTERVAL 400 HOUR),
(6, 'Submitted', 'Application sent.', 27, NOW() - INTERVAL 40 HOUR),
(7, 'Submitted', 'Application sent.', 28, NOW() - INTERVAL 260 HOUR),
(7, 'Reviewed', 'Profile looks relevant, moving to review.', 18, NOW() - INTERVAL 242 HOUR),
(7, 'Interview', 'Invited to an onsite interview.', 18, NOW() - INTERVAL 200 HOUR),
(8, 'Submitted', 'Application sent.', 28, NOW() - INTERVAL 350 HOUR),
(8, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 8, NOW() - INTERVAL 324 HOUR),
(8, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 9, NOW() - INTERVAL 260 HOUR),
(9, 'Submitted', 'Application sent.', 28, NOW() - INTERVAL 70 HOUR),
(10, 'Submitted', 'Application sent.', 30, NOW() - INTERVAL 6 HOUR),
(11, 'Submitted', 'Application sent.', 38, NOW() - INTERVAL 20 HOUR),
(12, 'Submitted', 'Application sent.', 46, NOW() - INTERVAL 30 HOUR),
(13, 'Submitted', 'Application sent.', 54, NOW() - INTERVAL 12 HOUR),
(14, 'Submitted', 'Application sent.', 30, NOW() - INTERVAL 292 HOUR),
(14, 'Reviewed', 'Profile looks relevant, moving to review.', 13, NOW() - INTERVAL 270 HOUR),
(14, 'Rejected', 'Position filled. Thank you for applying.', 13, NOW() - INTERVAL 208 HOUR),
(15, 'Submitted', 'Application sent.', 30, NOW() - INTERVAL 155 HOUR),
(16, 'Submitted', 'Application sent.', 30, NOW() - INTERVAL 218 HOUR),
(16, 'Reviewed', 'Profile looks relevant, moving to review.', 11, NOW() - INTERVAL 32 HOUR),
(17, 'Submitted', 'Application sent.', 30, NOW() - INTERVAL 318 HOUR),
(17, 'Reviewed', 'Profile looks relevant, moving to review.', 23, NOW() - INTERVAL 280 HOUR),
(17, 'Interview', 'Invited to an onsite interview.', 23, NOW() - INTERVAL 185 HOUR),
(17, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 23, NOW() - INTERVAL 118 HOUR),
(18, 'Submitted', 'Application sent.', 30, NOW() - INTERVAL 489 HOUR),
(18, 'Reviewed', 'Profile looks relevant, moving to review.', 15, NOW() - INTERVAL 326 HOUR),
(18, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 15, NOW() - INTERVAL 241 HOUR),
(19, 'Submitted', 'Application sent.', 31, NOW() - INTERVAL 33 HOUR),
(20, 'Submitted', 'Application sent.', 31, NOW() - INTERVAL 482 HOUR),
(21, 'Submitted', 'Application sent.', 32, NOW() - INTERVAL 84 HOUR),
(22, 'Submitted', 'Application sent.', 32, NOW() - INTERVAL 471 HOUR),
(22, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 23, NOW() - INTERVAL 444 HOUR),
(22, 'Interview', 'Invited to an onsite interview.', 23, NOW() - INTERVAL 366 HOUR),
(22, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 23, NOW() - INTERVAL 275 HOUR),
(23, 'Submitted', 'Application sent.', 32, NOW() - INTERVAL 719 HOUR),
(24, 'Submitted', 'Application sent.', 33, NOW() - INTERVAL 674 HOUR),
(24, 'Reviewed', 'Shortlisted for the next screening.', 13, NOW() - INTERVAL 638 HOUR),
(24, 'Interview', 'Interview scheduled. Please check your phone for the invitation.', 14, NOW() - INTERVAL 597 HOUR),
(24, 'Accepted', 'Offer accepted. Welcome to the team!', 14, NOW() - INTERVAL 466 HOUR),
(25, 'Submitted', 'Application sent.', 33, NOW() - INTERVAL 232 HOUR),
(25, 'Reviewed', 'Profile looks relevant, moving to review.', 23, NOW() - INTERVAL 197 HOUR),
(25, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 23, NOW() - INTERVAL 147 HOUR),
(26, 'Submitted', 'Application sent.', 34, NOW() - INTERVAL 230 HOUR),
(26, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 17, NOW() - INTERVAL 164 HOUR),
(26, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 17, NOW() - INTERVAL 124 HOUR),
(27, 'Submitted', 'Application sent.', 34, NOW() - INTERVAL 529 HOUR),
(27, 'Reviewed', 'Shortlisted for the next screening.', 17, NOW() - INTERVAL 497 HOUR),
(28, 'Submitted', 'Application sent.', 34, NOW() - INTERVAL 206 HOUR),
(28, 'Reviewed', 'Profile looks relevant, moving to review.', 23, NOW() - INTERVAL 126 HOUR),
(28, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 23, NOW() - INTERVAL 49 HOUR),
(29, 'Submitted', 'Application sent.', 34, NOW() - INTERVAL 91 HOUR),
(30, 'Submitted', 'Application sent.', 34, NOW() - INTERVAL 567 HOUR),
(30, 'Reviewed', 'Shortlisted for the next screening.', 19, NOW() - INTERVAL 406 HOUR),
(31, 'Submitted', 'Application sent.', 34, NOW() - INTERVAL 430 HOUR),
(32, 'Submitted', 'Application sent.', 34, NOW() - INTERVAL 286 HOUR),
(32, 'Reviewed', 'Shortlisted for the next screening.', 22, NOW() - INTERVAL 42 HOUR),
(33, 'Submitted', 'Application sent.', 35, NOW() - INTERVAL 843 HOUR),
(33, 'Reviewed', 'Shortlisted for the next screening.', 13, NOW() - INTERVAL 826 HOUR),
(34, 'Submitted', 'Application sent.', 35, NOW() - INTERVAL 736 HOUR),
(34, 'Reviewed', 'Profile looks relevant, moving to review.', 14, NOW() - INTERVAL 655 HOUR),
(35, 'Submitted', 'Application sent.', 35, NOW() - INTERVAL 733 HOUR),
(35, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 21, NOW() - INTERVAL 501 HOUR),
(35, 'Interview', 'Invited to an onsite interview.', 22, NOW() - INTERVAL 449 HOUR),
(35, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 22, NOW() - INTERVAL 288 HOUR),
(36, 'Submitted', 'Application sent.', 35, NOW() - INTERVAL 41 HOUR),
(37, 'Submitted', 'Application sent.', 36, NOW() - INTERVAL 37 HOUR),
(37, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 25, NOW() - INTERVAL 20 HOUR),
(38, 'Submitted', 'Application sent.', 36, NOW() - INTERVAL 309 HOUR),
(39, 'Submitted', 'Application sent.', 36, NOW() - INTERVAL 543 HOUR),
(40, 'Submitted', 'Application sent.', 36, NOW() - INTERVAL 164 HOUR),
(40, 'Reviewed', 'Profile looks relevant, moving to review.', 8, NOW() - INTERVAL 92 HOUR),
(41, 'Submitted', 'Application sent.', 37, NOW() - INTERVAL 25 HOUR),
(42, 'Submitted', 'Application sent.', 37, NOW() - INTERVAL 887 HOUR),
(42, 'Reviewed', 'Shortlisted for the next screening.', 17, NOW() - INTERVAL 839 HOUR),
(42, 'Interview', 'Interview scheduled. Please check your phone for the invitation.', 17, NOW() - INTERVAL 782 HOUR),
(42, 'Accepted', 'Offer accepted. Welcome to the team!', 17, NOW() - INTERVAL 621 HOUR),
(43, 'Submitted', 'Application sent.', 37, NOW() - INTERVAL 18 HOUR),
(44, 'Submitted', 'Application sent.', 38, NOW() - INTERVAL 245 HOUR),
(44, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 2, NOW() - INTERVAL 162 HOUR),
(45, 'Submitted', 'Application sent.', 38, NOW() - INTERVAL 426 HOUR),
(45, 'Reviewed', 'Profile looks relevant, moving to review.', 2, NOW() - INTERVAL 398 HOUR),
(45, 'Interview', 'Interview scheduled. Please check your phone for the invitation.', 4, NOW() - INTERVAL 350 HOUR),
(45, 'Accepted', 'Congratulations! Our team will contact you about the offer letter.', 4, NOW() - INTERVAL 225 HOUR),
(46, 'Submitted', 'Application sent.', 39, NOW() - INTERVAL 251 HOUR),
(47, 'Submitted', 'Application sent.', 39, NOW() - INTERVAL 227 HOUR),
(48, 'Submitted', 'Application sent.', 39, NOW() - INTERVAL 8 HOUR),
(49, 'Submitted', 'Application sent.', 39, NOW() - INTERVAL 572 HOUR),
(49, 'Reviewed', 'Profile looks relevant, moving to review.', 9, NOW() - INTERVAL 490 HOUR),
(49, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 8, NOW() - INTERVAL 430 HOUR),
(50, 'Submitted', 'Application sent.', 40, NOW() - INTERVAL 121 HOUR),
(50, 'Reviewed', 'Shortlisted for the next screening.', 25, NOW() - INTERVAL 69 HOUR),
(51, 'Submitted', 'Application sent.', 40, NOW() - INTERVAL 699 HOUR),
(52, 'Submitted', 'Application sent.', 40, NOW() - INTERVAL 31 HOUR),
(53, 'Submitted', 'Application sent.', 40, NOW() - INTERVAL 364 HOUR),
(54, 'Submitted', 'Application sent.', 40, NOW() - INTERVAL 265 HOUR),
(54, 'Reviewed', 'Shortlisted for the next screening.', 23, NOW() - INTERVAL 233 HOUR),
(54, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 23, NOW() - INTERVAL 186 HOUR),
(55, 'Submitted', 'Application sent.', 40, NOW() - INTERVAL 199 HOUR),
(55, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 23, NOW() - INTERVAL 115 HOUR),
(55, 'Interview', 'Invited to an onsite interview.', 23, NOW() - INTERVAL 85 HOUR),
(56, 'Submitted', 'Application sent.', 41, NOW() - INTERVAL 6 HOUR),
(57, 'Submitted', 'Application sent.', 41, NOW() - INTERVAL 153 HOUR),
(57, 'Reviewed', 'Profile looks relevant, moving to review.', 18, NOW() - INTERVAL 108 HOUR),
(58, 'Submitted', 'Application sent.', 42, NOW() - INTERVAL 625 HOUR),
(59, 'Submitted', 'Application sent.', 42, NOW() - INTERVAL 885 HOUR),
(60, 'Submitted', 'Application sent.', 42, NOW() - INTERVAL 723 HOUR),
(60, 'Reviewed', 'Shortlisted for the next screening.', 25, NOW() - INTERVAL 714 HOUR),
(61, 'Submitted', 'Application sent.', 42, NOW() - INTERVAL 475 HOUR),
(62, 'Submitted', 'Application sent.', 42, NOW() - INTERVAL 625 HOUR),
(62, 'Reviewed', 'Profile looks relevant, moving to review.', 22, NOW() - INTERVAL 296 HOUR),
(63, 'Submitted', 'Application sent.', 43, NOW() - INTERVAL 112 HOUR),
(63, 'Reviewed', 'Shortlisted for the next screening.', 14, NOW() - INTERVAL 22 HOUR),
(64, 'Submitted', 'Application sent.', 43, NOW() - INTERVAL 730 HOUR),
(64, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 13, NOW() - INTERVAL 686 HOUR),
(64, 'Interview', 'Interview scheduled. Please check your phone for the invitation.', 13, NOW() - INTERVAL 660 HOUR),
(64, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 14, NOW() - INTERVAL 533 HOUR),
(65, 'Submitted', 'Application sent.', 43, NOW() - INTERVAL 833 HOUR),
(65, 'Reviewed', 'Shortlisted for the next screening.', 13, NOW() - INTERVAL 810 HOUR),
(65, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 14, NOW() - INTERVAL 731 HOUR),
(66, 'Submitted', 'Application sent.', 43, NOW() - INTERVAL 97 HOUR),
(66, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 14, NOW() - INTERVAL 38 HOUR),
(67, 'Submitted', 'Application sent.', 44, NOW() - INTERVAL 552 HOUR),
(67, 'Reviewed', 'Shortlisted for the next screening.', 8, NOW() - INTERVAL 517 HOUR),
(67, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 8, NOW() - INTERVAL 414 HOUR),
(68, 'Submitted', 'Application sent.', 44, NOW() - INTERVAL 651 HOUR),
(68, 'Reviewed', 'Shortlisted for the next screening.', 8, NOW() - INTERVAL 578 HOUR),
(68, 'Interview', 'Interview scheduled. Please check your phone for the invitation.', 8, NOW() - INTERVAL 530 HOUR),
(68, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 8, NOW() - INTERVAL 466 HOUR),
(69, 'Submitted', 'Application sent.', 44, NOW() - INTERVAL 1108 HOUR),
(70, 'Submitted', 'Application sent.', 44, NOW() - INTERVAL 245 HOUR),
(71, 'Submitted', 'Application sent.', 45, NOW() - INTERVAL 131 HOUR),
(71, 'Reviewed', 'Profile looks relevant, moving to review.', 17, NOW() - INTERVAL 58 HOUR),
(72, 'Submitted', 'Application sent.', 45, NOW() - INTERVAL 240 HOUR),
(72, 'Reviewed', 'Profile looks relevant, moving to review.', 12, NOW() - INTERVAL 86 HOUR),
(73, 'Submitted', 'Application sent.', 45, NOW() - INTERVAL 363 HOUR),
(74, 'Submitted', 'Application sent.', 45, NOW() - INTERVAL 311 HOUR),
(75, 'Submitted', 'Application sent.', 45, NOW() - INTERVAL 11 HOUR),
(76, 'Submitted', 'Application sent.', 45, NOW() - INTERVAL 600 HOUR),
(76, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 20, NOW() - INTERVAL 268 HOUR),
(77, 'Submitted', 'Application sent.', 46, NOW() - INTERVAL 406 HOUR),
(77, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 2, NOW() - INTERVAL 360 HOUR),
(77, 'Interview', 'Online interview with the team lead next week.', 2, NOW() - INTERVAL 269 HOUR),
(77, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 3, NOW() - INTERVAL 129 HOUR),
(78, 'Submitted', 'Application sent.', 46, NOW() - INTERVAL 381 HOUR),
(79, 'Submitted', 'Application sent.', 46, NOW() - INTERVAL 8 HOUR),
(80, 'Submitted', 'Application sent.', 47, NOW() - INTERVAL 496 HOUR),
(81, 'Submitted', 'Application sent.', 47, NOW() - INTERVAL 515 HOUR),
(82, 'Submitted', 'Application sent.', 47, NOW() - INTERVAL 46 HOUR),
(83, 'Submitted', 'Application sent.', 48, NOW() - INTERVAL 599 HOUR),
(83, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 24, NOW() - INTERVAL 523 HOUR),
(83, 'Interview', 'Interview scheduled. Please check your phone for the invitation.', 25, NOW() - INTERVAL 470 HOUR),
(83, 'Accepted', 'Offer accepted. Welcome to the team!', 24, NOW() - INTERVAL 404 HOUR),
(84, 'Submitted', 'Application sent.', 48, NOW() - INTERVAL 9 HOUR),
(85, 'Submitted', 'Application sent.', 48, NOW() - INTERVAL 86 HOUR),
(85, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 23, NOW() - INTERVAL 42 HOUR),
(86, 'Submitted', 'Application sent.', 48, NOW() - INTERVAL 614 HOUR),
(86, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 23, NOW() - INTERVAL 536 HOUR),
(86, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 23, NOW() - INTERVAL 451 HOUR),
(87, 'Submitted', 'Application sent.', 48, NOW() - INTERVAL 628 HOUR),
(88, 'Submitted', 'Application sent.', 48, NOW() - INTERVAL 25 HOUR),
(88, 'Reviewed', 'Shortlisted for the next screening.', 25, NOW() - INTERVAL 3 HOUR),
(89, 'Submitted', 'Application sent.', 48, NOW() - INTERVAL 16 HOUR),
(90, 'Submitted', 'Application sent.', 49, NOW() - INTERVAL 102 HOUR),
(90, 'Reviewed', 'Shortlisted for the next screening.', 23, NOW() - INTERVAL 19 HOUR),
(91, 'Submitted', 'Application sent.', 49, NOW() - INTERVAL 96 HOUR),
(91, 'Reviewed', 'Shortlisted for the next screening.', 18, NOW() - INTERVAL 59 HOUR),
(91, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 18, NOW() - INTERVAL 6 HOUR),
(92, 'Submitted', 'Application sent.', 50, NOW() - INTERVAL 27 HOUR),
(93, 'Submitted', 'Application sent.', 50, NOW() - INTERVAL 318 HOUR),
(93, 'Reviewed', 'Profile looks relevant, moving to review.', 17, NOW() - INTERVAL 262 HOUR),
(93, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 17, NOW() - INTERVAL 170 HOUR),
(94, 'Submitted', 'Application sent.', 50, NOW() - INTERVAL 782 HOUR),
(94, 'Reviewed', 'Shortlisted for the next screening.', 12, NOW() - INTERVAL 400 HOUR),
(95, 'Submitted', 'Application sent.', 50, NOW() - INTERVAL 1025 HOUR),
(96, 'Submitted', 'Application sent.', 50, NOW() - INTERVAL 333 HOUR),
(96, 'Reviewed', 'Shortlisted for the next screening.', 20, NOW() - INTERVAL 181 HOUR),
(97, 'Submitted', 'Application sent.', 51, NOW() - INTERVAL 1077 HOUR),
(97, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 13, NOW() - INTERVAL 1041 HOUR),
(97, 'Rejected', 'Position filled. Thank you for applying.', 13, NOW() - INTERVAL 959 HOUR),
(98, 'Submitted', 'Application sent.', 51, NOW() - INTERVAL 243 HOUR),
(98, 'Reviewed', 'Profile looks relevant, moving to review.', 23, NOW() - INTERVAL 202 HOUR),
(98, 'Rejected', 'Position filled. Thank you for applying.', 23, NOW() - INTERVAL 137 HOUR),
(99, 'Submitted', 'Application sent.', 51, NOW() - INTERVAL 639 HOUR),
(99, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 13, NOW() - INTERVAL 628 HOUR),
(99, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 14, NOW() - INTERVAL 576 HOUR),
(100, 'Submitted', 'Application sent.', 51, NOW() - INTERVAL 314 HOUR),
(100, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 13, NOW() - INTERVAL 270 HOUR),
(101, 'Submitted', 'Application sent.', 52, NOW() - INTERVAL 213 HOUR),
(102, 'Submitted', 'Application sent.', 52, NOW() - INTERVAL 10 HOUR),
(103, 'Submitted', 'Application sent.', 52, NOW() - INTERVAL 131 HOUR),
(103, 'Reviewed', 'Shortlisted for the next screening.', 3, NOW() - INTERVAL 95 HOUR),
(103, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 3, NOW() - INTERVAL 17 HOUR),
(104, 'Submitted', 'Application sent.', 52, NOW() - INTERVAL 150 HOUR),
(104, 'Reviewed', 'Profile looks relevant, moving to review.', 18, NOW() - INTERVAL 62 HOUR),
(105, 'Submitted', 'Application sent.', 53, NOW() - INTERVAL 300 HOUR),
(106, 'Submitted', 'Application sent.', 53, NOW() - INTERVAL 939 HOUR),
(106, 'Reviewed', 'Profile looks relevant, moving to review.', 12, NOW() - INTERVAL 683 HOUR),
(107, 'Submitted', 'Application sent.', 53, NOW() - INTERVAL 827 HOUR),
(107, 'Reviewed', 'Shortlisted for the next screening.', 17, NOW() - INTERVAL 762 HOUR),
(107, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 17, NOW() - INTERVAL 728 HOUR),
(108, 'Submitted', 'Application sent.', 53, NOW() - INTERVAL 976 HOUR),
(109, 'Submitted', 'Application sent.', 53, NOW() - INTERVAL 836 HOUR),
(110, 'Submitted', 'Application sent.', 53, NOW() - INTERVAL 693 HOUR),
(110, 'Reviewed', 'Profile looks relevant, moving to review.', 17, NOW() - INTERVAL 657 HOUR),
(111, 'Submitted', 'Application sent.', 54, NOW() - INTERVAL 756 HOUR),
(111, 'Reviewed', 'Shortlisted for the next screening.', 2, NOW() - INTERVAL 700 HOUR),
(112, 'Submitted', 'Application sent.', 54, NOW() - INTERVAL 969 HOUR),
(112, 'Reviewed', 'Profile looks relevant, moving to review.', 14, NOW() - INTERVAL 920 HOUR),
(113, 'Submitted', 'Application sent.', 55, NOW() - INTERVAL 496 HOUR),
(114, 'Submitted', 'Application sent.', 55, NOW() - INTERVAL 467 HOUR),
(115, 'Submitted', 'Application sent.', 55, NOW() - INTERVAL 48 HOUR),
(116, 'Submitted', 'Application sent.', 55, NOW() - INTERVAL 750 HOUR),
(116, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 4, NOW() - INTERVAL 739 HOUR),
(116, 'Rejected', 'Position filled. Thank you for applying.', 3, NOW() - INTERVAL 654 HOUR),
(117, 'Submitted', 'Application sent.', 55, NOW() - INTERVAL 40 HOUR),
(118, 'Submitted', 'Application sent.', 56, NOW() - INTERVAL 163 HOUR),
(119, 'Submitted', 'Application sent.', 56, NOW() - INTERVAL 646 HOUR),
(119, 'Reviewed', 'Profile looks relevant, moving to review.', 23, NOW() - INTERVAL 629 HOUR),
(119, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 23, NOW() - INTERVAL 553 HOUR),
(120, 'Submitted', 'Application sent.', 56, NOW() - INTERVAL 12 HOUR),
(121, 'Submitted', 'Application sent.', 56, NOW() - INTERVAL 26 HOUR),
(122, 'Submitted', 'Application sent.', 56, NOW() - INTERVAL 326 HOUR),
(122, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 23, NOW() - INTERVAL 274 HOUR),
(123, 'Submitted', 'Application sent.', 56, NOW() - INTERVAL 600 HOUR),
(123, 'Reviewed', 'Profile looks relevant, moving to review.', 24, NOW() - INTERVAL 568 HOUR),
(124, 'Submitted', 'Application sent.', 57, NOW() - INTERVAL 543 HOUR),
(124, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 14, NOW() - INTERVAL 454 HOUR),
(124, 'Rejected', 'Position filled. Thank you for applying.', 13, NOW() - INTERVAL 368 HOUR),
(125, 'Submitted', 'Application sent.', 57, NOW() - INTERVAL 228 HOUR),
(125, 'Reviewed', 'Profile looks relevant, moving to review.', 10, NOW() - INTERVAL 20 HOUR),
(126, 'Submitted', 'Application sent.', 57, NOW() - INTERVAL 784 HOUR),
(126, 'Reviewed', 'Profile looks relevant, moving to review.', 18, NOW() - INTERVAL 775 HOUR),
(127, 'Submitted', 'Application sent.', 58, NOW() - INTERVAL 83 HOUR),
(128, 'Submitted', 'Application sent.', 58, NOW() - INTERVAL 911 HOUR),
(129, 'Submitted', 'Application sent.', 58, NOW() - INTERVAL 361 HOUR),
(129, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 20, NOW() - INTERVAL 309 HOUR),
(129, 'Interview', 'Online interview with the team lead next week.', 19, NOW() - INTERVAL 247 HOUR),
(129, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 19, NOW() - INTERVAL 109 HOUR),
(130, 'Submitted', 'Application sent.', 58, NOW() - INTERVAL 53 HOUR),
(131, 'Submitted', 'Application sent.', 59, NOW() - INTERVAL 635 HOUR),
(131, 'Reviewed', 'Profile looks relevant, moving to review.', 14, NOW() - INTERVAL 566 HOUR),
(131, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 13, NOW() - INTERVAL 470 HOUR),
(132, 'Submitted', 'Application sent.', 59, NOW() - INTERVAL 223 HOUR),
(132, 'Reviewed', 'Profile looks relevant, moving to review.', 14, NOW() - INTERVAL 199 HOUR),
(133, 'Submitted', 'Application sent.', 59, NOW() - INTERVAL 263 HOUR),
(133, 'Reviewed', 'Shortlisted for the next screening.', 13, NOW() - INTERVAL 254 HOUR),
(133, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 13, NOW() - INTERVAL 153 HOUR),
(134, 'Submitted', 'Application sent.', 59, NOW() - INTERVAL 134 HOUR),
(134, 'Reviewed', 'Shortlisted for the next screening.', 25, NOW() - INTERVAL 74 HOUR),
(134, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 24, NOW() - INTERVAL 36 HOUR),
(135, 'Submitted', 'Application sent.', 60, NOW() - INTERVAL 499 HOUR),
(135, 'Reviewed', 'Profile looks relevant, moving to review.', 15, NOW() - INTERVAL 223 HOUR),
(136, 'Submitted', 'Application sent.', 60, NOW() - INTERVAL 56 HOUR),
(136, 'Reviewed', 'Profile looks relevant, moving to review.', 9, NOW() - INTERVAL 28 HOUR),
(136, 'Interview', 'Invited to an onsite interview.', 8, NOW() - INTERVAL 3 HOUR),
(137, 'Submitted', 'Application sent.', 60, NOW() - INTERVAL 32 HOUR),
(138, 'Submitted', 'Application sent.', 60, NOW() - INTERVAL 233 HOUR),
(138, 'Reviewed', 'Shortlisted for the next screening.', 24, NOW() - INTERVAL 193 HOUR),
(138, 'Interview', 'Online interview with the team lead next week.', 25, NOW() - INTERVAL 108 HOUR),
(138, 'Rejected', 'Position filled. Thank you for applying.', 25, NOW() - INTERVAL 17 HOUR),
(139, 'Submitted', 'Application sent.', 60, NOW() - INTERVAL 90 HOUR),
(139, 'Reviewed', 'Profile looks relevant, moving to review.', 25, NOW() - INTERVAL 61 HOUR),
(140, 'Submitted', 'Application sent.', 61, NOW() - INTERVAL 862 HOUR),
(140, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 17, NOW() - INTERVAL 845 HOUR),
(140, 'Interview', 'Interview scheduled. Please check your phone for the invitation.', 17, NOW() - INTERVAL 805 HOUR),
(140, 'Accepted', 'Congratulations! Our team will contact you about the offer letter.', 17, NOW() - INTERVAL 693 HOUR),
(141, 'Submitted', 'Application sent.', 61, NOW() - INTERVAL 810 HOUR),
(141, 'Reviewed', 'Profile looks relevant, moving to review.', 17, NOW() - INTERVAL 763 HOUR),
(142, 'Submitted', 'Application sent.', 61, NOW() - INTERVAL 1075 HOUR),
(142, 'Reviewed', 'Shortlisted for the next screening.', 17, NOW() - INTERVAL 993 HOUR),
(142, 'Interview', 'Interview scheduled. Please check your phone for the invitation.', 17, NOW() - INTERVAL 961 HOUR),
(142, 'Rejected', 'Position filled. Thank you for applying.', 17, NOW() - INTERVAL 846 HOUR),
(143, 'Submitted', 'Application sent.', 61, NOW() - INTERVAL 248 HOUR),
(143, 'Reviewed', 'Shortlisted for the next screening.', 13, NOW() - INTERVAL 159 HOUR),
(143, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 13, NOW() - INTERVAL 133 HOUR),
(144, 'Submitted', 'Application sent.', 61, NOW() - INTERVAL 231 HOUR),
(145, 'Submitted', 'Application sent.', 62, NOW() - INTERVAL 480 HOUR),
(146, 'Submitted', 'Application sent.', 62, NOW() - INTERVAL 430 HOUR),
(146, 'Reviewed', 'Profile looks relevant, moving to review.', 3, NOW() - INTERVAL 403 HOUR),
(146, 'Interview', 'Invited to an onsite interview.', 2, NOW() - INTERVAL 308 HOUR),
(146, 'Accepted', 'Offer accepted. Welcome to the team!', 4, NOW() - INTERVAL 200 HOUR),
(147, 'Submitted', 'Application sent.', 62, NOW() - INTERVAL 945 HOUR),
(147, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 23, NOW() - INTERVAL 865 HOUR),
(148, 'Submitted', 'Application sent.', 62, NOW() - INTERVAL 660 HOUR),
(148, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 4, NOW() - INTERVAL 599 HOUR),
(148, 'Interview', 'Online interview with the team lead next week.', 3, NOW() - INTERVAL 522 HOUR),
(148, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 2, NOW() - INTERVAL 457 HOUR),
(149, 'Submitted', 'Application sent.', 63, NOW() - INTERVAL 608 HOUR),
(150, 'Submitted', 'Application sent.', 63, NOW() - INTERVAL 162 HOUR),
(150, 'Reviewed', 'Profile looks relevant, moving to review.', 2, NOW() - INTERVAL 125 HOUR),
(150, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 3, NOW() - INTERVAL 8 HOUR),
(151, 'Submitted', 'Application sent.', 63, NOW() - INTERVAL 396 HOUR),
(152, 'Submitted', 'Application sent.', 63, NOW() - INTERVAL 26 HOUR),
(153, 'Submitted', 'Application sent.', 63, NOW() - INTERVAL 26 HOUR),
(154, 'Submitted', 'Application sent.', 64, NOW() - INTERVAL 100 HOUR),
(155, 'Submitted', 'Application sent.', 64, NOW() - INTERVAL 388 HOUR),
(155, 'Reviewed', 'Thank you for applying. We are reviewing your profile.', 18, NOW() - INTERVAL 364 HOUR),
(155, 'Rejected', 'We have decided not to continue this time. Feel free to apply for other roles.', 18, NOW() - INTERVAL 263 HOUR),
(156, 'Submitted', 'Application sent.', 64, NOW() - INTERVAL 170 HOUR),
(156, 'Reviewed', 'Profile looks relevant, moving to review.', 23, NOW() - INTERVAL 130 HOUR),
(156, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 23, NOW() - INTERVAL 30 HOUR),
(157, 'Submitted', 'Application sent.', 65, NOW() - INTERVAL 369 HOUR),
(157, 'Reviewed', 'Shortlisted for the next screening.', 18, NOW() - INTERVAL 345 HOUR),
(157, 'Rejected', 'Thank you for your time. We chose a candidate whose experience matches the role more closely.', 18, NOW() - INTERVAL 284 HOUR),
(158, 'Submitted', 'Application sent.', 65, NOW() - INTERVAL 10 HOUR),
(159, 'Submitted', 'Application sent.', 66, NOW() - INTERVAL 945 HOUR),
(160, 'Submitted', 'Application sent.', 66, NOW() - INTERVAL 525 HOUR),
(160, 'Reviewed', 'Profile looks relevant, moving to review.', 22, NOW() - INTERVAL 288 HOUR),
(160, 'Rejected', 'Position filled. Thank you for applying.', 22, NOW() - INTERVAL 238 HOUR),
(161, 'Submitted', 'Application sent.', 66, NOW() - INTERVAL 253 HOUR),
(162, 'Submitted', 'Application sent.', 66, NOW() - INTERVAL 311 HOUR),
(163, 'Submitted', 'Application sent.', 66, NOW() - INTERVAL 45 HOUR),
(164, 'Submitted', 'Application sent.', 66, NOW() - INTERVAL 722 HOUR),
(165, 'Submitted', 'Application sent.', 66, NOW() - INTERVAL 26 HOUR);

-- Saved jobs
INSERT INTO `saved_jobs` (user_id, job_id, saved_at) VALUES
(27, 2, NOW() - INTERVAL 50 HOUR),
(27, 67, NOW() - INTERVAL 30 HOUR),
(27, 7, NOW() - INTERVAL 20 HOUR),
(27, 36, NOW() - INTERVAL 10 HOUR),
(28, 52, NOW() - INTERVAL 40 HOUR),
(31, 61, NOW() - INTERVAL 97 HOUR),
(31, 1, NOW() - INTERVAL 113 HOUR),
(32, 70, NOW() - INTERVAL 121 HOUR),
(33, 71, NOW() - INTERVAL 178 HOUR),
(33, 25, NOW() - INTERVAL 143 HOUR),
(33, 66, NOW() - INTERVAL 188 HOUR),
(34, 31, NOW() - INTERVAL 112 HOUR),
(35, 3, NOW() - INTERVAL 17 HOUR),
(37, 69, NOW() - INTERVAL 88 HOUR),
(38, 20, NOW() - INTERVAL 87 HOUR),
(39, 11, NOW() - INTERVAL 172 HOUR),
(40, 51, NOW() - INTERVAL 27 HOUR),
(41, 3, NOW() - INTERVAL 166 HOUR),
(41, 22, NOW() - INTERVAL 135 HOUR),
(42, 50, NOW() - INTERVAL 49 HOUR),
(42, 33, NOW() - INTERVAL 196 HOUR),
(42, 7, NOW() - INTERVAL 40 HOUR),
(43, 78, NOW() - INTERVAL 151 HOUR),
(43, 34, NOW() - INTERVAL 134 HOUR),
(43, 55, NOW() - INTERVAL 199 HOUR),
(44, 4, NOW() - INTERVAL 147 HOUR),
(45, 18, NOW() - INTERVAL 183 HOUR),
(45, 68, NOW() - INTERVAL 45 HOUR),
(48, 32, NOW() - INTERVAL 190 HOUR),
(48, 41, NOW() - INTERVAL 182 HOUR),
(49, 21, NOW() - INTERVAL 101 HOUR),
(49, 71, NOW() - INTERVAL 161 HOUR),
(51, 69, NOW() - INTERVAL 89 HOUR),
(52, 69, NOW() - INTERVAL 172 HOUR),
(53, 43, NOW() - INTERVAL 51 HOUR),
(53, 57, NOW() - INTERVAL 102 HOUR),
(57, 49, NOW() - INTERVAL 69 HOUR),
(58, 77, NOW() - INTERVAL 115 HOUR),
(58, 71, NOW() - INTERVAL 37 HOUR),
(58, 58, NOW() - INTERVAL 157 HOUR),
(60, 28, NOW() - INTERVAL 94 HOUR),
(61, 32, NOW() - INTERVAL 54 HOUR),
(61, 73, NOW() - INTERVAL 88 HOUR),
(61, 78, NOW() - INTERVAL 122 HOUR),
(62, 30, NOW() - INTERVAL 106 HOUR),
(62, 43, NOW() - INTERVAL 134 HOUR),
(64, 72, NOW() - INTERVAL 86 HOUR),
(65, 2, NOW() - INTERVAL 114 HOUR);

-- Saved preferences
INSERT INTO `preferences` (user_id, category_id, job_type, work_mode, city) VALUES
(27, 2, NULL, 'Hybrid', 'Jakarta'),
(28, 3, 'Full-time', NULL, 'Bandung'),
(32, 5, 'Full-time', NULL, 'Semarang'),
(34, 6, NULL, NULL, 'Denpasar'),
(35, 9, 'Full-time', NULL, NULL),
(38, 2, 'Full-time', NULL, NULL),
(40, 3, NULL, NULL, NULL),
(44, 5, 'Full-time', NULL, 'Semarang'),
(46, 2, NULL, NULL, 'Denpasar'),
(48, 5, NULL, NULL, 'Tangerang'),
(52, 8, NULL, NULL, 'Denpasar'),
(56, 5, NULL, NULL, 'Semarang'),
(57, 7, NULL, NULL, 'Tangerang'),
(58, 6, NULL, NULL, NULL),
(61, 10, NULL, NULL, 'Semarang'),
(62, 2, 'Full-time', NULL, NULL),
(64, 5, NULL, NULL, NULL),
(66, 6, NULL, NULL, NULL);

-- Job reports
INSERT INTO `job_reports` (job_id, user_id, reason, details, status, handled_by, created_at, handled_at) VALUES
(61, 33, 'Asks for money', 'After I applied, the recruiter messaged me on WhatsApp and asked me to transfer Rp 350.000 for a "training uniform" before the interview.', 'open', NULL, NOW() - INTERVAL 20 HOUR, NULL),
(42, 37, 'Discriminatory requirement', 'The recruiter said only applicants under 25 years old and unmarried will be processed. This is not written in the job post.', 'open', NULL, NOW() - INTERVAL 44 HOUR, NULL),
(16, 40, 'Misleading salary', 'I think the salary is lower in reality.', 'dismissed', 1, NOW() - INTERVAL 200 HOUR, NOW() - INTERVAL 180 HOUR),
(12, 42, 'Fake company', 'The interview address is a private house and they asked for my original diploma to be held by the company.', 'actioned', 1, NOW() - INTERVAL 300 HOUR, NOW() - INTERVAL 270 HOUR),
(68, 46, 'Other', 'The deadline in the chat was different from the one on the job post.', 'open', NULL, NOW() - INTERVAL 8 HOUR, NULL);

SET FOREIGN_KEY_CHECKS = 1;
