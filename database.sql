CREATE DATABASE IF NOT EXISTS women_fintech;
USE women_fintech;

CREATE TABLE members (
    id INT PRIMARY KEY AUTO_INCREMENT,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('member', 'mentor', 'admin') DEFAULT 'member',
    profession VARCHAR(100),
    company VARCHAR(100),
    expertise TEXT,
    linkedin_profile VARCHAR(255),
    bio TEXT,
    profile_photo VARCHAR(255),
    experience_years INT CHECK (experience_years>=0),
    status ENUM('active','pending','inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE resources (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    resource_type ENUM('article', 'tutorial', 'video', 'podcast', 'pdf', 'presentation') NOT NULL,
    category VARCHAR(100),
    resource_url VARCHAR(255),
    file_path VARCHAR(255),
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES members(id) ON DELETE SET NULL
);

CREATE TABLE events (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    event_date DATETIME NOT NULL,
    location VARCHAR(255),
    event_type ENUM('workshop', 'mentoring', 'networking','conference'),
    event_format ENUM('online','offline') NOT NULL,
    meeting_url VARCHAR(255),
    max_participants INT CHECK (max_participants > 0),
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES members(id) ON DELETE SET NULL
);

CREATE TABLE event_registrations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    member_id INT NOT NULL,
    event_id INT NOT NULL,
    registration_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status ENUM('confirmed', 'waiting', 'cancelled') DEFAULT 'confirmed',
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    UNIQUE(member_id, event_id)
);

CREATE TABLE event_feedback (
    id INT PRIMARY KEY AUTO_INCREMENT,
    registration_id INT NOT NULL UNIQUE,
    rating INT NOT NULL,
    comment TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CHECK (rating BETWEEN 1 AND 5),
    FOREIGN KEY (registration_id) REFERENCES event_registrations(id) ON DELETE CASCADE
);

CREATE TABLE mentorships (
    id INT PRIMARY KEY AUTO_INCREMENT,
    mentor_id INT NOT NULL,
    mentee_id INT NOT NULL,
    goals TEXT,
    progress INT NOT NULL DEFAULT 0,
    status ENUM('pending', 'active','completed','rejected') DEFAULT 'pending',
    start_date DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CHECK (progress BETWEEN 0 AND 100),
    FOREIGN KEY (mentor_id) REFERENCES members(id) ON DELETE CASCADE,
    FOREIGN KEY (mentee_id) REFERENCES members(id) ON DELETE CASCADE,
    CHECK (mentor_id <> mentee_id),
    UNIQUE(mentor_id, mentee_id)
);

CREATE TABLE mentorship_sessions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    mentorship_id INT NOT NULL,
    session_date DATETIME NOT NULL,
    topic VARCHAR(255),
    notes TEXT,
    meeting_url VARCHAR(255),
    status ENUM('scheduled','completed','cancelled') DEFAULT 'scheduled',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (mentorship_id) REFERENCES mentorships(id) ON DELETE CASCADE
);

CREATE TABLE mentorship_feedback (
    id INT PRIMARY KEY AUTO_INCREMENT,
    session_id INT NOT NULL UNIQUE,
    rating INT NOT NULL,
    comment TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (session_id) REFERENCES mentorship_sessions(id) ON DELETE CASCADE,
    CHECK (rating BETWEEN 1 AND 5)
);

CREATE TABLE jobs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    company VARCHAR(100) NOT NULL,
    location VARCHAR(255),
    job_type ENUM('full-time','part-time','internship') NOT NULL,
    work_type ENUM('remote','hybrid','on-site') NOT NULL,
    requirements TEXT NOT NULL,
    posted_by INT,
    deadline DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (posted_by) REFERENCES members(id) ON DELETE SET NULL
);

CREATE TABLE job_applications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    job_id INT NOT NULL,
    member_id INT NOT NULL,
    cover_letter TEXT,
    cv_path VARCHAR(255),
    status ENUM('pending','reviewed','accepted','rejected') DEFAULT 'pending',
    application_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE,
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE,
    UNIQUE(job_id, member_id)
);