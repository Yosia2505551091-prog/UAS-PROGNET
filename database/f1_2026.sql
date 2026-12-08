-- =====================================================================
-- Formula 1 World Championship 2026  -  skema database MySQL
-- Butuh MySQL 8.0.16+ (atau MariaDB 10.5+): memakai window function,
-- generated column, CHECK constraint, dan view.
-- Satu file: skema + data awal. Impor sekali: mysql -u root < database/f1_2026.sql
-- (menghapus dan membuat ulang semua tabel, hati-hati bila sudah ada data)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS f1_2026
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE f1_2026;

SET NAMES utf8mb4;

-- Bersihkan dulu supaya skema bisa dijalankan ulang (hati-hati: menghapus data)
DROP VIEW  IF EXISTS v_constructor_standings;
DROP VIEW  IF EXISTS v_constructor_round_points;
DROP VIEW  IF EXISTS v_driver_standings;
DROP VIEW  IF EXISTS v_reserve_entries;
DROP VIEW  IF EXISTS v_fulltime_entries;
DROP TABLE IF EXISTS race_results;
DROP TABLE IF EXISTS rounds;
DROP TABLE IF EXISTS points_system;
DROP TABLE IF EXISTS entries;
DROP TABLE IF EXISTS drivers;
DROP TABLE IF EXISTS tracks;
DROP TABLE IF EXISTS teams;
DROP TABLE IF EXISTS engines;
DROP TABLE IF EXISTS countries;
DROP TABLE IF EXISTS seasons;
DROP TABLE IF EXISTS admin_users;

-- ---------------------------------------------------------------------
-- Data acuan
-- ---------------------------------------------------------------------

CREATE TABLE seasons (
    id    SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    year  SMALLINT UNSIGNED NOT NULL,
    title VARCHAR(120)      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_seasons_year (year)
) ENGINE=InnoDB;

CREATE TABLE engines (
    id   TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(40)      NOT NULL,                -- Honda RBPT, Mercedes, Ferrari, Renault
    PRIMARY KEY (id),
    UNIQUE KEY uq_engines_name (name)
) ENGINE=InnoDB;

-- code = kode ISO 2 huruf yang juga dipakai flagcdn.com
-- URL bendera: CONCAT('https://flagcdn.com/w20/', code, '.png')
CREATE TABLE countries (
    code CHAR(2)      NOT NULL,
    name VARCHAR(60)  NOT NULL,
    PRIMARY KEY (code),
    UNIQUE KEY uq_countries_name (name)
) ENGINE=InnoDB;

CREATE TABLE teams (
    id         TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,   -- urutan tampil = urutan id
    slug       VARCHAR(20)      NOT NULL,                  -- sama dengan kelas CSS: ferrari, redbull, rb, ...
    name       VARCHAR(80)      NOT NULL,
    engine_id  TINYINT UNSIGNED NOT NULL,
    wiki_url   VARCHAR(255)     NULL,
    logo_url   VARCHAR(255)     NULL,                      -- belum semua tim punya logo di website
    PRIMARY KEY (id),
    UNIQUE KEY uq_teams_slug (slug),
    UNIQUE KEY uq_teams_name (name),
    CONSTRAINT fk_teams_engine FOREIGN KEY (engine_id) REFERENCES engines (id)
) ENGINE=InnoDB;

CREATE TABLE tracks (
    id             SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,  -- urutan tampil = urutan id
    category       ENUM('main','bonus') NOT NULL,
    grand_prix     VARCHAR(60)       NOT NULL,                 -- boleh sama (mis. "France" ada dua sirkuit)
    circuit        VARCHAR(160)      NOT NULL,                 -- teks sirkuit persis seperti di website
    wiki_url       VARCHAR(255)      NULL,
    length_km      DECIMAL(3,1)      NULL,                     -- NULL = tampil "—"
    length_alt_km  DECIMAL(3,1)      NULL,                     -- layout kedua, mis. Aragon "5.3 / 5.0"
    PRIMARY KEY (id),
    KEY idx_tracks_category (category, id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Pembalap dan entri
--   drivers = orang (unik per nama)
--   entries = pembalap yang terdaftar di sebuah tim pada sebuah musim.
--   Satu pembalap bisa punya beberapa entri (mis. Ricciardo: full time di
--   Racing Bulls, reserve di Red Bull).
-- ---------------------------------------------------------------------

CREATE TABLE drivers (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name          VARCHAR(100) NOT NULL,
    country_code  CHAR(2)      NOT NULL,
    wiki_url      VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_drivers_name (name),
    CONSTRAINT fk_drivers_country FOREIGN KEY (country_code) REFERENCES countries (code)
) ENGINE=InnoDB;

CREATE TABLE entries (
    id          INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    season_id   SMALLINT UNSIGNED NOT NULL,
    driver_id   INT UNSIGNED      NOT NULL,
    team_id     TINYINT UNSIGNED  NOT NULL,
    kind        ENUM('full_time','reserve')     NOT NULL,
    status      ENUM('First','Second','Reserve') NOT NULL,
    car_number  TINYINT UNSIGNED  NOT NULL,

    -- Aturan dari admin.js: nomor unik hanya di antara pembalap full time,
    -- dan tiap tim punya satu First + satu Second. NULL tidak dianggap bentrok.
    ft_number   TINYINT UNSIGNED GENERATED ALWAYS AS (IF(kind = 'full_time', car_number, NULL)) STORED,
    ft_slot     VARCHAR(10)      GENERATED ALWAYS AS (IF(kind = 'full_time', status, NULL)) STORED,

    PRIMARY KEY (id),
    UNIQUE KEY uq_entry_person_team (season_id, team_id, driver_id),
    UNIQUE KEY uq_entry_ft_number   (season_id, ft_number),
    UNIQUE KEY uq_entry_ft_slot     (season_id, team_id, ft_slot),
    KEY idx_entry_kind (season_id, kind, team_id),
    KEY idx_entry_driver (driver_id),
    CONSTRAINT fk_entry_season FOREIGN KEY (season_id) REFERENCES seasons (id),
    CONSTRAINT fk_entry_driver FOREIGN KEY (driver_id) REFERENCES drivers (id) ON DELETE CASCADE,
    CONSTRAINT fk_entry_team   FOREIGN KEY (team_id)   REFERENCES teams (id),
    CONSTRAINT ck_entry_number CHECK (car_number BETWEEN 1 AND 99),
    CONSTRAINT ck_entry_status CHECK (
        (kind = 'full_time' AND status IN ('First','Second')) OR
        (kind = 'reserve'   AND status = 'Reserve')
    )
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Klasemen
--   rounds        = kolom ronde di tabel klasemen (sprint juga satu kolom)
--   race_results  = poin satu pembalap full time pada satu ronde
--                   (sudah termasuk poin sprint, pole, dan fastest lap)
--   Klasemen konstruktor TIDAK disimpan: dihitung lewat view dari poin pembalap.
-- ---------------------------------------------------------------------

CREATE TABLE rounds (
    id         SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id  SMALLINT UNSIGNED NOT NULL,
    round_no   TINYINT UNSIGNED  NOT NULL,
    name       VARCHAR(60)       NOT NULL,        -- label kolom, mis. "Germany Sprint"
    is_sprint  TINYINT(1)        NOT NULL DEFAULT 0,
    track_id   SMALLINT UNSIGNED NULL,            -- NULL kalau sirkuitnya belum dipastikan
    PRIMARY KEY (id),
    UNIQUE KEY uq_round_no (season_id, round_no),
    CONSTRAINT fk_round_season FOREIGN KEY (season_id) REFERENCES seasons (id),
    CONSTRAINT fk_round_track  FOREIGN KEY (track_id)  REFERENCES tracks (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE race_results (
    round_id  SMALLINT UNSIGNED NOT NULL,
    entry_id  INT UNSIGNED      NOT NULL,
    points    SMALLINT UNSIGNED NOT NULL DEFAULT 0,   -- 0 = tampil "–"
    PRIMARY KEY (round_id, entry_id),
    KEY idx_results_entry (entry_id),
    CONSTRAINT fk_result_round FOREIGN KEY (round_id) REFERENCES rounds (id)  ON DELETE CASCADE,
    -- RESTRICT: pembalap yang sudah punya poin tidak bisa dihapus begitu saja
    CONSTRAINT fk_result_entry FOREIGN KEY (entry_id) REFERENCES entries (id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Tabel "Points System": posisi 1-15 + bonus pole dan fastest lap
CREATE TABLE points_system (
    id              TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category        ENUM('position','pole_position','fastest_lap') NOT NULL,
    position        TINYINT UNSIGNED NULL,           -- NULL untuk pole / fastest lap
    feature_points  TINYINT UNSIGNED NOT NULL,
    sprint_points   TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_points (category, position)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Admin (halaman login.html / admin.html)
--   Simpan hash dari password_hash() PHP, jangan pernah password asli.
-- ---------------------------------------------------------------------

CREATE TABLE admin_users (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username       VARCHAR(50)  NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,
    created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at  TIMESTAMP    NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_username (username)
) ENGINE=InnoDB;

-- =====================================================================
-- VIEW
-- =====================================================================

-- fulltime.html
CREATE VIEW v_fulltime_entries AS
SELECT  e.season_id,
        e.id          AS entry_id,
        e.car_number,
        d.name        AS driver,
        d.wiki_url    AS driver_wiki,
        c.code        AS country_code,
        c.name        AS nationality,
        t.id          AS team_id,
        t.slug        AS team_slug,
        t.name        AS team,
        t.logo_url,
        g.name        AS engine,
        e.status
FROM entries e
JOIN drivers   d ON d.id = e.driver_id
JOIN countries c ON c.code = d.country_code
JOIN teams     t ON t.id = e.team_id
JOIN engines   g ON g.id = t.engine_id
WHERE e.kind = 'full_time';

-- reserves.html
CREATE VIEW v_reserve_entries AS
SELECT  e.season_id,
        e.id          AS entry_id,
        e.car_number,
        d.name        AS driver,
        d.wiki_url    AS driver_wiki,
        c.code        AS country_code,
        c.name        AS nationality,
        t.id          AS team_id,
        t.slug        AS team_slug,
        t.name        AS team,
        e.status
FROM entries e
JOIN drivers   d ON d.id = e.driver_id
JOIN countries c ON c.code = d.country_code
JOIN teams     t ON t.id = e.team_id
WHERE e.kind = 'reserve';

-- Klasemen pembalap.
-- countback = daftar poin per ronde diurutkan dari besar ke kecil, diisi nol
-- di kiri (fixed width) supaya bisa dibandingkan sebagai teks. Dipakai sebagai
-- pemecah seri: skor ronde terbaik menang, lalu terbaik kedua, dst.
CREATE VIEW v_driver_standings AS
SELECT  s.*,
        RANK() OVER (PARTITION BY s.season_id ORDER BY s.total_points DESC, s.countback DESC) AS position
FROM (
    SELECT  e.season_id,
            e.id         AS entry_id,
            e.car_number,
            d.name       AS driver,
            d.wiki_url   AS driver_wiki,
            c.code       AS country_code,
            c.name       AS nationality,
            t.id         AS team_id,
            t.slug       AS team_slug,
            t.name       AS team,
            SUM(r.points) AS total_points,
            GROUP_CONCAT(LPAD(r.points, 3, '0') ORDER BY r.points DESC SEPARATOR '') AS countback
    FROM entries e
    JOIN drivers   d ON d.id = e.driver_id
    JOIN countries c ON c.code = d.country_code
    JOIN teams     t ON t.id = e.team_id
    JOIN race_results r ON r.entry_id = e.id
    WHERE e.kind = 'full_time'
    GROUP BY e.id, e.season_id, e.car_number, d.name, d.wiki_url, c.code, c.name, t.id, t.slug, t.name
) s;

-- Poin tim per ronde = jumlah poin kedua pembalapnya pada ronde itu
CREATE VIEW v_constructor_round_points AS
SELECT  e.season_id,
        e.team_id,
        r.round_id,
        SUM(r.points) AS points
FROM race_results r
JOIN entries e ON e.id = r.entry_id AND e.kind = 'full_time'
GROUP BY e.season_id, e.team_id, r.round_id;

-- Klasemen konstruktor
CREATE VIEW v_constructor_standings AS
SELECT  s.*,
        RANK() OVER (PARTITION BY s.season_id ORDER BY s.total_points DESC, s.countback DESC) AS position
FROM (
    SELECT  p.season_id,
            t.id        AS team_id,
            t.slug      AS team_slug,
            t.name      AS team,
            t.wiki_url  AS team_wiki,
            g.name      AS engine,
            SUM(p.points) AS total_points,
            GROUP_CONCAT(LPAD(p.points, 3, '0') ORDER BY p.points DESC SEPARATOR '') AS countback
    FROM v_constructor_round_points p
    JOIN teams   t ON t.id = p.team_id
    JOIN engines g ON g.id = t.engine_id
    GROUP BY p.season_id, t.id, t.slug, t.name, t.wiki_url, g.name
) s;

-- =====================================================================
-- DATA AWAL (dibuat otomatis dari file HTML website)
-- =====================================================================

INSERT INTO seasons (id, year, title) VALUES (1, 2026, 'Formula 1 World Championship 2026');

INSERT INTO engines (id, name) VALUES
    (1, 'Honda RBPT'),
    (2, 'Mercedes'),
    (3, 'Ferrari'),
    (4, 'Renault');

INSERT INTO countries (code, name) VALUES
    ('ar', 'Argentina'),
    ('au', 'Australia'),
    ('at', 'Austria'),
    ('be', 'Belgium'),
    ('br', 'Brazil'),
    ('bg', 'Bulgaria'),
    ('ca', 'Canada'),
    ('cn', 'China'),
    ('cz', 'Czechia'),
    ('dk', 'Denmark'),
    ('fi', 'Finland'),
    ('fr', 'France'),
    ('de', 'Germany'),
    ('gb', 'Great Britain'),
    ('ir', 'IR Iran'),
    ('in', 'India'),
    ('id', 'Indonesia'),
    ('ie', 'Ireland'),
    ('it', 'Italy'),
    ('jp', 'Japan'),
    ('la', 'Laos'),
    ('my', 'Malaysia'),
    ('mx', 'Mexico'),
    ('mc', 'Monaco'),
    ('nl', 'Netherlands'),
    ('nz', 'New Zealand'),
    ('ph', 'Philippines'),
    ('pl', 'Poland'),
    ('pt', 'Portugal'),
    ('sa', 'Saudi Arabia'),
    ('sg', 'Singapore'),
    ('za', 'South Africa'),
    ('kr', 'South Korea'),
    ('es', 'Spain'),
    ('se', 'Sweden'),
    ('ch', 'Switzerland'),
    ('th', 'Thailand'),
    ('ae', 'UAE'),
    ('us', 'USA'),
    ('ye', 'Yemen');

INSERT INTO teams (id, slug, name, engine_id, wiki_url, logo_url) VALUES
    (1, 'redbull', 'Oracle Red Bull Racing', 1, 'https://en.wikipedia.org/wiki/Red_Bull_Racing', 'https://upload.wikimedia.org/wikipedia/en/2/21/Red_Bull_Racing_logo.svg'),
    (2, 'mclaren', 'McLaren Formula 1 Team', 2, 'https://en.wikipedia.org/wiki/McLaren', 'https://upload.wikimedia.org/wikipedia/en/9/9a/McLaren_Racing_logo.svg'),
    (3, 'ferrari', 'Scuderia Ferrari HP', 3, 'https://en.wikipedia.org/wiki/Scuderia_Ferrari', 'https://upload.wikimedia.org/wikipedia/en/d/d9/Scuderia_Ferrari_Logo.svg'),
    (4, 'mercedes', 'Mercedes-AMG Petronas', 2, 'https://en.wikipedia.org/wiki/Mercedes-Benz_in_Formula_One', 'https://upload.wikimedia.org/wikipedia/en/9/9c/Mercedes_AMG_Petronas_F1_Team_logo.svg'),
    (5, 'williams', 'Atlassian Williams', 2, 'https://en.wikipedia.org/wiki/Williams_Racing', 'https://upload.wikimedia.org/wikipedia/en/5/59/Williams_Racing_logo.svg'),
    (6, 'alpine', 'BWT Alpine F1 Team', 4, 'https://en.wikipedia.org/wiki/Alpine_F1_Team', 'https://upload.wikimedia.org/wikipedia/en/3/3e/BWT_Alpine_F1_Team_Logo.svg'),
    (7, 'rb', 'Visa Cash App Racing Bulls', 1, 'https://en.wikipedia.org/wiki/Racing_Bulls', 'https://upload.wikimedia.org/wikipedia/commons/b/b2/Scuderia_AlphaTauri_Logo.svg'),
    (8, 'aston', 'Aston Martin Aramco', 2, 'https://en.wikipedia.org/wiki/Aston_Martin_in_Formula_One', 'https://upload.wikimedia.org/wikipedia/en/4/4f/Aston_Martin_F1_Team_Logo.svg'),
    (9, 'apxgp', 'Expensify APXGP Hispania', 2, 'https://en.wikipedia.org/wiki/HRT_Formula_1_Team', NULL),
    (10, 'haas', 'MoneyGram Haas F1 Team', 3, 'https://en.wikipedia.org/wiki/Haas_F1_Team', 'https://upload.wikimedia.org/wikipedia/commons/3/3d/Haas_F1_Team_Logo.svg'),
    (11, 'manor', 'Pertamina Manor Andretti', 4, 'https://en.wikipedia.org/wiki/Manor_Motorsport', NULL),
    (12, 'sauber', 'Stake F1 Team Kick Sauber', 3, 'https://en.wikipedia.org/wiki/Sauber_Motorsport', 'https://upload.wikimedia.org/wikipedia/commons/6/6a/Alfa_Romeo_F1_Team_Stake_Logo.svg'),
    (13, 'caterham', 'AirAsia Caterham F1 Team', 4, 'https://en.wikipedia.org/wiki/Caterham_F1', NULL);

INSERT INTO tracks (id, category, grand_prix, circuit, wiki_url, length_km, length_alt_km) VALUES
    (1, 'main', 'Australia', 'Albert Park Circuit, Melbourne', 'https://en.wikipedia.org/wiki/Albert_Park_Circuit', 5.2, NULL),
    (2, 'main', 'China', 'Shanghai International Circuit, Shanghai', 'https://en.wikipedia.org/wiki/Shanghai_International_Circuit', 5.5, NULL),
    (3, 'main', 'Japan', 'Suzuka International Racing Course, Suzuka', 'https://en.wikipedia.org/wiki/Suzuka_International_Racing_Course', 5.8, NULL),
    (4, 'main', 'Bahrain', 'Bahrain International Circuit, Sakhir', 'https://en.wikipedia.org/wiki/Bahrain_International_Circuit', 5.4, NULL),
    (5, 'main', 'Saudi Arabia', 'Jeddah Corniche Circuit, Jeddah', 'https://en.wikipedia.org/wiki/Jeddah_Corniche_Circuit', 6.2, NULL),
    (6, 'main', 'Miami', 'Miami International Autodrome, Miami Gardens, Florida', 'https://en.wikipedia.org/wiki/Miami_International_Autodrome', 5.4, NULL),
    (7, 'main', 'Emilia Romagna', 'Autodromo Internazionale Enzo e Dino Ferrari, Imola', 'https://en.wikipedia.org/wiki/Imola_Circuit', 4.9, NULL),
    (8, 'main', 'Monaco', 'Circuit de Monaco, Monaco', 'https://en.wikipedia.org/wiki/Circuit_de_Monaco', 3.3, NULL),
    (9, 'main', 'Spain/Catalonia', 'Circuit de Barcelona-Catalunya, Montmeló', 'https://en.wikipedia.org/wiki/Circuit_de_Barcelona-Catalunya', 4.7, NULL),
    (10, 'main', 'Canada', 'Circuit Gilles Villeneuve, Montreal', 'https://en.wikipedia.org/wiki/Circuit_Gilles_Villeneuve', 4.4, NULL),
    (11, 'main', 'Austria', 'Red Bull Ring, Spielberg', 'https://en.wikipedia.org/wiki/Red_Bull_Ring', 4.3, NULL),
    (12, 'main', 'Great Britain', 'Silverstone Circuit, Silverstone', 'https://en.wikipedia.org/wiki/Silverstone_Circuit', 5.9, NULL),
    (13, 'main', 'Belgium', 'Circuit de Spa-Francorchamps, Stavelot', 'https://en.wikipedia.org/wiki/Circuit_de_Spa-Francorchamps', 7.0, NULL),
    (14, 'main', 'Hungary', 'Hungaroring, Mogyoród', 'https://en.wikipedia.org/wiki/Hungaroring', 4.4, NULL),
    (15, 'main', 'Netherlands', 'Circuit Zandvoort, Zandvoort', 'https://en.wikipedia.org/wiki/Circuit_Zandvoort', 4.3, NULL),
    (16, 'main', 'Italy', 'Monza Circuit, Monza', 'https://en.wikipedia.org/wiki/Monza_Circuit', 5.8, NULL),
    (17, 'main', 'Azerbaijan', 'Baku City Circuit, Baku', 'https://en.wikipedia.org/wiki/Baku_City_Circuit', 6.0, NULL),
    (18, 'main', 'Singapore', 'Marina Bay Street Circuit, Singapore', 'https://en.wikipedia.org/wiki/Marina_Bay_Street_Circuit', 4.9, NULL),
    (19, 'main', 'USA', 'Circuit of the Americas, Austin, Texas', 'https://en.wikipedia.org/wiki/Circuit_of_the_Americas', 5.5, NULL),
    (20, 'main', 'Mexico', 'Autódromo Hermanos Rodríguez, Mexico City', 'https://en.wikipedia.org/wiki/Aut%C3%B3dromo_Hermanos_Rodr%C3%ADguez', 4.3, NULL),
    (21, 'main', 'Brazil', 'Interlagos Circuit, São Paulo', 'https://en.wikipedia.org/wiki/Interlagos_Circuit', 4.3, NULL),
    (22, 'main', 'Las Vegas', 'Las Vegas Strip Circuit, Paradise, Nevada', 'https://en.wikipedia.org/wiki/Las_Vegas_Strip_Circuit', 6.2, NULL),
    (23, 'main', 'Qatar', 'Lusail International Circuit, Lusail', 'https://en.wikipedia.org/wiki/Lusail_International_Circuit', 5.4, NULL),
    (24, 'main', 'United Arab Emirates', 'Yas Marina Circuit, Abu Dhabi', 'https://en.wikipedia.org/wiki/Yas_Marina_Circuit', 5.3, NULL),
    (25, 'bonus', 'Korea', 'Korea International Circuit, Yeongam', 'https://en.wikipedia.org/wiki/Korea_International_Circuit', 5.6, NULL),
    (26, 'bonus', 'Germany', 'Hockenheimring, Hockenheim', 'https://en.wikipedia.org/wiki/Hockenheimring', 4.6, NULL),
    (27, 'bonus', 'France', 'Circuit Paul Ricard, Le Castellet', 'https://en.wikipedia.org/wiki/Circuit_Paul_Ricard', 5.8, NULL),
    (28, 'bonus', 'Indianapolis', 'Indianapolis Motor Speedway F1 Layout, Speedway', 'https://en.wikipedia.org/wiki/Indianapolis_Motor_Speedway', 4.0, NULL),
    (29, 'bonus', 'Indonesia', 'Pertamina Mandalika International Street Circuit, Mandalika', 'https://en.wikipedia.org/wiki/Mandalika_International_Street_Circuit', 4.3, NULL),
    (30, 'bonus', 'Argentina', 'Autódromo Oscar y Juan Gálvez, Buenos Aires', 'https://en.wikipedia.org/wiki/Aut%C3%B3dromo_Oscar_y_Juan_G%C3%A1lvez', NULL, NULL),
    (31, 'bonus', 'Styria', 'Red Bull Ring, Spielberg (MotoGP Layout)', 'https://en.wikipedia.org/wiki/Red_Bull_Ring', 4.3, NULL),
    (32, 'bonus', 'Sakhir', 'Bahrain International Circuit, Sakhir (Outer Circuit)', 'https://en.wikipedia.org/wiki/Bahrain_International_Circuit', 3.5, NULL),
    (33, 'bonus', 'Manama', 'Bahrain International Circuit, Sakhir (Endurance Circuit)', 'https://en.wikipedia.org/wiki/Bahrain_International_Circuit', 6.3, NULL),
    (34, 'bonus', 'Flanders', 'Circuit Zolder, Heusden-Zolder', 'https://en.wikipedia.org/wiki/Zolder_Circuit', 4.0, NULL),
    (35, 'bonus', 'Wallonia', 'Nivelles-Baulers, Nivelles', 'https://en.wikipedia.org/wiki/Nivelles-Baulers', 3.7, NULL),
    (36, 'bonus', 'Le Mans', 'Bugatti Circuit, Le Mans', 'https://en.wikipedia.org/wiki/Bugatti_Circuit', 4.1, NULL),
    (37, 'bonus', 'France', 'Circuit de Nevers Magny-Cours, Magny-Cours', 'https://en.wikipedia.org/wiki/Circuit_de_Nevers_Magny-Cours', 4.4, NULL),
    (38, 'bonus', 'Luxembourg, Eifel, Europe', 'Nürburgring, Nürburg', 'https://en.wikipedia.org/wiki/N%C3%BCrburgring', 5.1, NULL),
    (39, 'bonus', 'India', 'Buddh International Circuit, Greater Noida', 'https://en.wikipedia.org/wiki/Buddh_International_Circuit', 5.1, NULL),
    (40, 'bonus', 'Tuscany', 'Autodromo Internazionale del Mugello, Scarperia e San Piero', 'https://en.wikipedia.org/wiki/Mugello_Circuit', 5.2, NULL),
    (41, 'bonus', 'Pasific', 'Fuji Speedway, Oyama', 'https://en.wikipedia.org/wiki/Fuji_Speedway', 4.5, NULL),
    (42, 'bonus', 'Malaysia', 'Sepang International Circuit, Sepang', 'https://en.wikipedia.org/wiki/Sepang_International_Circuit', 5.5, NULL),
    (43, 'bonus', 'Portugal', 'Algarve International Circuit, Portimão', 'https://en.wikipedia.org/wiki/Algarve_International_Circuit', 4.6, NULL),
    (44, 'bonus', 'Portugal', 'Autódromo do Estoril, Estoril', 'https://en.wikipedia.org/wiki/Estoril_Circuit', 4.3, NULL),
    (45, 'bonus', 'Russia', 'Sochi Autodrom, Sochi', 'https://en.wikipedia.org/wiki/Sochi_Autodrom', 5.8, NULL),
    (46, 'bonus', 'South Africa', 'Kyalami Grand Prix Circuit, Midrand', 'https://en.wikipedia.org/wiki/Kyalami', 4.2, NULL),
    (47, 'bonus', 'Andalusia', 'Circuito Permanente de Jerez, Jerez de la Frontera', 'https://en.wikipedia.org/wiki/Circuito_de_Jerez', 4.2, NULL),
    (48, 'bonus', 'Aragon', 'MotorLand Aragón, Alcañiz', 'https://en.wikipedia.org/wiki/MotorLand_Arag%C3%B3n', 5.3, 5.0),
    (49, 'bonus', 'Valencia', 'Circuit de la Comunitat Valenciana Ricardo Tormo, Valencia', 'https://en.wikipedia.org/wiki/Circuit_Ricardo_Tormo', 4.0, NULL),
    (50, 'bonus', 'Europe', 'Valencia Street Circuit, Valencia', 'https://en.wikipedia.org/wiki/Valencia_Street_Circuit', 5.4, NULL),
    (51, 'bonus', 'Madrid', 'Circuito Permanente del Jarama, San Sebastián de los Reyes', 'https://en.wikipedia.org/wiki/Circuito_del_Jarama', 5.4, NULL),
    (52, 'bonus', 'Spain', 'Madring, Barajas', 'https://en.wikipedia.org/wiki/Madring', 5.4, NULL),
    (53, 'bonus', 'Turkiye', 'Istanbul Park, Istanbul', 'https://en.wikipedia.org/wiki/Istanbul_Park', 5.3, NULL),
    (54, 'bonus', 'Europe', 'Brands Hatch Circuit, West Kingsdown', 'https://en.wikipedia.org/wiki/Brands_Hatch', 4.2, NULL),
    (55, 'bonus', 'Europe', 'Donington Park, Castle Donington', 'https://en.wikipedia.org/wiki/Donington_Park', 4.0, NULL),
    (56, 'bonus', 'Rio de Janeiro', 'Autódromo Internacional Nelson Piquet, Rio de Janeiro', 'https://en.wikipedia.org/wiki/Aut%C3%B3dromo_Internacional_Nelson_Piquet', 4.9, NULL),
    (57, 'bonus', 'Argentina', 'Autódromo Termas de Río Hondo, Termas de Río Hondo', 'https://en.wikipedia.org/wiki/Aut%C3%B3dromo_Termas_de_R%C3%ADo_Hondo', 4.8, NULL),
    (58, 'bonus', 'Czechia', 'Automotodrom Brno, Brno', 'https://en.wikipedia.org/wiki/Brno_Circuit', 5.4, NULL),
    (59, 'bonus', 'Thailand', 'Buriram International Circuit, Buriram', 'https://en.wikipedia.org/wiki/Buriram_International_Circuit', 4.5, NULL),
    (60, 'bonus', 'San Marino', 'Misano World Circuit, Misano Adriatico', 'https://en.wikipedia.org/wiki/Misano_World_Circuit_Marco_Simoncelli', 4.2, NULL),
    (61, 'bonus', 'Macao', 'Guia Circuit, Macau', 'https://en.wikipedia.org/wiki/Guia_Circuit', 6.1, NULL),
    (62, 'bonus', 'Netherlands', 'TT Circuit Assen, Assen', 'https://en.wikipedia.org/wiki/TT_Circuit_Assen', 4.5, NULL),
    (63, 'bonus', 'Slovakia', 'Automotodróm Slovakia Ring, Orechová Potôň', 'https://en.wikipedia.org/wiki/Slovakia_Ring', 5.9, NULL),
    (64, 'bonus', 'Dubai', 'Dubai Autodrome, Dubai', 'https://en.wikipedia.org/wiki/Dubai_Autodrome', 5.3, NULL),
    (65, 'bonus', 'Kuwait', 'Kuwait Motor Town, Ahmadi Governorate', 'https://en.wikipedia.org/wiki/Kuwait_Motor_Town', 5.6, NULL),
    (66, 'bonus', 'Vietnam', 'Hanoi Street Circuit, Nam Từ Liêm, Hanoi', 'https://en.wikipedia.org/wiki/Hanoi_Street_Circuit', 5.6, NULL);

INSERT INTO drivers (id, name, country_code, wiki_url) VALUES
    (1, 'Max Verstappen', 'nl', 'https://en.wikipedia.org/wiki/Max_Verstappen'),
    (2, 'Sergio Perez', 'fr', 'https://en.wikipedia.org/wiki/Sergio_P%C3%A9rez'),
    (3, 'Choi Sooyoung', 'mc', 'https://en.wikipedia.org/wiki/Choi_Sooyoung'),
    (4, 'Im Yoona', 'ye', 'https://en.wikipedia.org/wiki/Im_Yoona'),
    (5, 'Charles Leclerc', 'mc', 'https://en.wikipedia.org/wiki/Charles_Leclerc'),
    (6, 'Carlos Sainz Jr', 'es', 'https://en.wikipedia.org/wiki/Carlos_Sainz_Jr.'),
    (7, 'Ning Yizhuo (Ningning)', 'cn', 'https://en.wikipedia.org/wiki/Ningning'),
    (8, 'Kim Minjeong (Winter)', 'kr', 'https://en.wikipedia.org/wiki/Winter_(singer)'),
    (9, 'Alexander Albon', 'th', 'https://en.wikipedia.org/wiki/Alexander_Albon'),
    (10, 'Logan Sargeant', 'au', 'https://en.wikipedia.org/wiki/Logan_Sargeant'),
    (11, 'Shin Ryu-jin', 'kr', 'https://en.wikipedia.org/wiki/Shin_Ryu-jin'),
    (12, 'Choi Ji-su (Lia)', 'ca', 'https://en.wikipedia.org/wiki/Lia_(singer)'),
    (13, 'Daniel Ricciardo', 'au', 'https://en.wikipedia.org/wiki/Daniel_Ricciardo'),
    (14, 'Yuki Tsunoda', 'jp', 'https://en.wikipedia.org/wiki/Yuki_Tsunoda'),
    (15, 'Fernando Alonso', 'nz', 'https://en.wikipedia.org/wiki/Fernando_Alonso'),
    (16, 'Lance Stroll', 'id', 'https://en.wikipedia.org/wiki/Lance_Stroll'),
    (17, 'Kim So-jeong (Sowon)', 'au', 'https://en.wikipedia.org/wiki/Kim_So-jung_(singer)'),
    (18, 'Choi Yu-na (Yuju)', 'id', 'https://en.wikipedia.org/wiki/Choi_Yu-na'),
    (19, 'Jang Wonyoung', 'kr', 'https://en.wikipedia.org/wiki/Jang_Wonyoung'),
    (20, 'Huh Yunjin', 'us', 'https://en.wikipedia.org/wiki/Huh_Yunjin'),
    (21, 'Jung Eun-bi (Eunha)', 'nz', 'https://en.wikipedia.org/wiki/Eunha'),
    (22, 'Kim Ye-won (Umji)', 'id', 'https://en.wikipedia.org/wiki/Umji'),
    (23, 'Lee Soon-kyu (Sunny)', 'kr', 'https://en.wikipedia.org/wiki/Sunny_(singer)'),
    (24, 'Lee Jieun (IU)', 'kr', 'https://en.wikipedia.org/wiki/IU_(singer)'),
    (25, 'Nico Hulkenberg', 'de', 'https://en.wikipedia.org/wiki/Nico_H%C3%BClkenberg'),
    (26, 'Kevin Magnussen', 'dk', 'https://en.wikipedia.org/wiki/Kevin_Magnussen'),
    (27, 'Oliver Bearman', 'gb', 'https://en.wikipedia.org/wiki/Oliver_Bearman'),
    (28, 'Arthur Leclerc', 'mc', 'https://en.wikipedia.org/wiki/Arthur_Leclerc'),
    (29, 'Choi Yena', 'kr', 'https://en.wikipedia.org/wiki/Choi_Yena'),
    (30, 'Jo Yuri', 'kr', 'https://en.wikipedia.org/wiki/Jo_Yuri'),
    (31, 'Kim Hyeong-seo (BIBI)', 'id', 'https://en.wikipedia.org/wiki/Bibi_(singer)'),
    (32, 'Lee Youngji', 'id', 'https://en.wikipedia.org/wiki/Lee_Young-ji'),
    (33, 'Han Sohee', 'kr', 'https://en.wikipedia.org/wiki/Han_So-hee'),
    (34, 'Jessica Jung', 'kr', 'https://en.wikipedia.org/wiki/Jessica_Jung'),
    (35, 'Liam Lawson', 'us', 'https://en.wikipedia.org/wiki/Liam_Lawson'),
    (36, 'Nikola Tsolov', 'bg', 'https://en.wikipedia.org/wiki/Nikola_Tsolov'),
    (37, 'Oliver Goethe', 'sa', 'https://en.wikipedia.org/wiki/Oliver_Goethe'),
    (38, 'Isack Hadjar', 'jp', 'https://en.wikipedia.org/wiki/Isack_Hadjar'),
    (39, 'Arvid Lindblad', 'jp', 'https://en.wikipedia.org/wiki/Arvid_Lindblad'),
    (40, 'Franco Colapinto', 'ar', 'https://en.wikipedia.org/wiki/Franco_Colapinto'),
    (41, 'Ayumu Iwasa', 'id', 'https://en.wikipedia.org/wiki/Ayumu_Iwasa'),
    (42, 'Pepe Martí', 'pt', 'https://en.wikipedia.org/wiki/Pepe_Mart%C3%AD'),
    (43, 'Aeri Uchinaga (Giselle)', 'la', 'https://en.wikipedia.org/wiki/Giselle_(singer)'),
    (44, 'Naoi Rei', 'jp', 'https://en.wikipedia.org/wiki/Rei_Naoi'),
    (45, 'Kim Minju', 'kr', 'https://en.wikipedia.org/wiki/Kim_Min-ju'),
    (46, 'Yoo Jimin (Karina)', 'kr', 'https://en.wikipedia.org/wiki/Karina_(singer)'),
    (47, 'Seo Juhyun (Seohyun)', 'nl', 'https://en.wikipedia.org/wiki/Seohyun'),
    (48, 'Kwon Yuri', 'ir', 'https://en.wikipedia.org/wiki/Kwon_Yuri'),
    (49, 'Kim Gaeul', 'kr', 'https://en.wikipedia.org/wiki/Gaeul'),
    (50, 'Lee Hyunseo (Leeseo)', 'id', 'https://en.wikipedia.org/wiki/Leeseo'),
    (51, 'Kim Jiwon (Liz)', 'de', 'https://en.wikipedia.org/wiki/Liz_(South_Korean_singer)'),
    (52, 'An Yujin', 'kr', 'https://en.wikipedia.org/wiki/An_Yujin'),
    (53, 'Park Jimin', 'id', 'https://en.wikipedia.org/wiki/Jimin'),
    (54, 'Jack Aitken', 'id', 'https://en.wikipedia.org/wiki/Jack_Aitken'),
    (55, 'Kim Taehyung (V)', 'id', 'https://en.wikipedia.org/wiki/V_(singer)'),
    (56, 'Felipe Drugovich', 'id', 'https://en.wikipedia.org/wiki/Felipe_Drugovich'),
    (57, 'Roman Staněk', 'au', 'https://en.wikipedia.org/wiki/Roman_Stan%C4%9Bk'),
    (58, 'Kim Ji-won (actress)', 'id', 'https://en.wikipedia.org/wiki/Kim_Ji-won_(actress)'),
    (59, 'Bae Jin-young (Punch)', 'id', 'https://en.wikipedia.org/wiki/Punch_(singer)'),
    (60, 'Park Sojin (Girl''s Day)', 'id', 'https://en.wikipedia.org/wiki/Park_So-jin'),
    (61, 'Hwang Eun-bi (SinB)', 'au', 'https://en.wikipedia.org/wiki/SinB'),
    (62, 'Shin Yu-na', 'kr', 'https://en.wikipedia.org/wiki/Shin_Yu-na'),
    (63, 'Hwang Ye-ji', 'kr', 'https://en.wikipedia.org/wiki/Hwang_Ye-ji'),
    (64, 'Lee Chae-ryeong', 'kr', 'https://en.wikipedia.org/wiki/Lee_Chae-ryeong'),
    (65, 'Simona De Silvestro', 'id', 'https://en.wikipedia.org/wiki/Simona_de_Silvestro'),
    (66, 'Jung Ye-rin (Yerin)', 'au', 'https://en.wikipedia.org/wiki/Yerin_(singer)'),
    (67, 'Valtteri Bottas', 'au', 'https://en.wikipedia.org/wiki/Valtteri_Bottas'),
    (68, 'Zhou Guanyu', 'au', 'https://en.wikipedia.org/wiki/Zhou_Guanyu');

INSERT INTO entries (id, season_id, driver_id, team_id, kind, status, car_number) VALUES
    (1, 1, 1, 1, 'full_time', 'First', 1),
    (2, 1, 2, 1, 'full_time', 'Second', 11),
    (3, 1, 3, 2, 'full_time', 'First', 4),
    (4, 1, 4, 2, 'full_time', 'Second', 81),
    (5, 1, 5, 3, 'full_time', 'First', 16),
    (6, 1, 6, 3, 'full_time', 'Second', 55),
    (7, 1, 7, 4, 'full_time', 'First', 44),
    (8, 1, 8, 4, 'full_time', 'Second', 63),
    (9, 1, 9, 5, 'full_time', 'First', 23),
    (10, 1, 10, 5, 'full_time', 'Second', 2),
    (11, 1, 11, 6, 'full_time', 'First', 10),
    (12, 1, 12, 6, 'full_time', 'Second', 31),
    (13, 1, 13, 7, 'full_time', 'First', 3),
    (14, 1, 14, 7, 'full_time', 'Second', 22),
    (15, 1, 15, 8, 'full_time', 'First', 14),
    (16, 1, 16, 8, 'full_time', 'Second', 18),
    (17, 1, 17, 9, 'full_time', 'First', 7),
    (18, 1, 18, 9, 'full_time', 'Second', 9),
    (19, 1, 19, 10, 'full_time', 'First', 27),
    (20, 1, 20, 10, 'full_time', 'Second', 20),
    (21, 1, 21, 11, 'full_time', 'First', 19),
    (22, 1, 22, 11, 'full_time', 'Second', 26),
    (23, 1, 23, 12, 'full_time', 'First', 77),
    (24, 1, 24, 12, 'full_time', 'Second', 24),
    (25, 1, 25, 13, 'full_time', 'First', 37),
    (26, 1, 26, 13, 'full_time', 'Second', 87),
    (27, 1, 27, 3, 'reserve', 'Reserve', 38),
    (28, 1, 28, 3, 'reserve', 'Reserve', 39),
    (29, 1, 29, 10, 'reserve', 'Reserve', 51),
    (30, 1, 30, 10, 'reserve', 'Reserve', 50),
    (31, 1, 31, 10, 'reserve', 'Reserve', 36),
    (32, 1, 32, 10, 'reserve', 'Reserve', 99),
    (33, 1, 33, 12, 'reserve', 'Reserve', 98),
    (34, 1, 34, 12, 'reserve', 'Reserve', 97),
    (35, 1, 13, 1, 'reserve', 'Reserve', 3),
    (36, 1, 14, 1, 'reserve', 'Reserve', 22),
    (37, 1, 35, 1, 'reserve', 'Reserve', 30),
    (38, 1, 36, 1, 'reserve', 'Reserve', 91),
    (39, 1, 37, 1, 'reserve', 'Reserve', 15),
    (40, 1, 38, 1, 'reserve', 'Reserve', 6),
    (41, 1, 39, 1, 'reserve', 'Reserve', 41),
    (42, 1, 40, 1, 'reserve', 'Reserve', 5),
    (43, 1, 35, 7, 'reserve', 'Reserve', 30),
    (44, 1, 38, 7, 'reserve', 'Reserve', 6),
    (45, 1, 39, 7, 'reserve', 'Reserve', 41),
    (46, 1, 41, 7, 'reserve', 'Reserve', 40),
    (47, 1, 36, 7, 'reserve', 'Reserve', 91),
    (48, 1, 37, 7, 'reserve', 'Reserve', 15),
    (49, 1, 42, 7, 'reserve', 'Reserve', 21),
    (50, 1, 43, 4, 'reserve', 'Reserve', 42),
    (51, 1, 44, 4, 'reserve', 'Reserve', 70),
    (52, 1, 45, 4, 'reserve', 'Reserve', 72),
    (53, 1, 46, 4, 'reserve', 'Reserve', 12),
    (54, 1, 47, 2, 'reserve', 'Reserve', 28),
    (55, 1, 48, 2, 'reserve', 'Reserve', 29),
    (56, 1, 49, 2, 'reserve', 'Reserve', 89),
    (57, 1, 50, 2, 'reserve', 'Reserve', 92),
    (58, 1, 51, 2, 'reserve', 'Reserve', 74),
    (59, 1, 52, 2, 'reserve', 'Reserve', 47),
    (60, 1, 53, 5, 'reserve', 'Reserve', 46),
    (61, 1, 54, 5, 'reserve', 'Reserve', 45),
    (62, 1, 55, 5, 'reserve', 'Reserve', 43),
    (63, 1, 56, 8, 'reserve', 'Reserve', 34),
    (64, 1, 57, 8, 'reserve', 'Reserve', 35),
    (65, 1, 58, 9, 'reserve', 'Reserve', 70),
    (66, 1, 59, 9, 'reserve', 'Reserve', 80),
    (67, 1, 60, 9, 'reserve', 'Reserve', 90),
    (68, 1, 61, 9, 'reserve', 'Reserve', 8),
    (69, 1, 62, 6, 'reserve', 'Reserve', 13),
    (70, 1, 63, 6, 'reserve', 'Reserve', 61),
    (71, 1, 64, 6, 'reserve', 'Reserve', 62),
    (72, 1, 65, 11, 'reserve', 'Reserve', 94),
    (73, 1, 66, 11, 'reserve', 'Reserve', 53),
    (74, 1, 67, 13, 'reserve', 'Reserve', 82),
    (75, 1, 68, 13, 'reserve', 'Reserve', 88);

-- track_id NULL = pasangan sirkuit belum pasti: 'USA East' (USA atau Miami?), 'France' (ada dua sirkuit
-- bonus), 'Spain' (Catalonia atau Madring?). Isi sendiri lewat UPDATE rounds SET track_id = ...
INSERT INTO rounds (id, season_id, round_no, name, is_sprint, track_id) VALUES
    (1, 1, 1, 'Australia', 0, 1),
    (2, 1, 2, 'Korea', 0, 25),
    (3, 1, 3, 'China', 0, 2),
    (4, 1, 4, 'Japan', 0, 3),
    (5, 1, 5, 'Bahrain', 0, 4),
    (6, 1, 6, 'Saudi Arabia', 0, 5),
    (7, 1, 7, 'USA East', 0, NULL),
    (8, 1, 8, 'Germany Sprint', 1, 26),
    (9, 1, 9, 'Germany', 0, 26),
    (10, 1, 10, 'France', 0, NULL),
    (11, 1, 11, 'Monaco', 0, 8),
    (12, 1, 12, 'Spain', 0, NULL),
    (13, 1, 13, 'Canada', 0, 10),
    (14, 1, 14, 'Austria', 0, 11),
    (15, 1, 15, 'Great Britain', 0, 12);

INSERT INTO race_results (round_id, entry_id, points) VALUES
    (1, 1, 29),
    (2, 1, 13),
    (3, 1, 14),
    (4, 1, 25),
    (5, 1, 10),
    (6, 1, 0),
    (7, 1, 29),
    (8, 1, 10),
    (9, 1, 25),
    (10, 1, 20),
    (11, 1, 20),
    (12, 1, 13),
    (13, 1, 0),
    (14, 1, 26),
    (15, 1, 29),
    (1, 2, 16),
    (2, 2, 0),
    (3, 2, 25),
    (4, 2, 0),
    (5, 2, 13),
    (6, 2, 29),
    (7, 2, 11),
    (8, 2, 5),
    (9, 2, 11),
    (10, 2, 29),
    (11, 2, 25),
    (12, 2, 10),
    (13, 2, 0),
    (14, 2, 0),
    (15, 2, 0),
    (1, 13, 10),
    (2, 13, 5),
    (3, 13, 9),
    (4, 13, 0),
    (5, 13, 16),
    (6, 13, 3),
    (7, 13, 13),
    (8, 13, 9),
    (9, 13, 16),
    (10, 13, 0),
    (11, 13, 9),
    (12, 13, 0),
    (13, 13, 29),
    (14, 13, 7),
    (15, 13, 4),
    (1, 8, 0),
    (2, 8, 6),
    (3, 8, 10),
    (4, 8, 5),
    (5, 8, 8),
    (6, 8, 16),
    (7, 8, 4),
    (8, 8, 8),
    (9, 8, 13),
    (10, 8, 8),
    (11, 8, 8),
    (12, 8, 9),
    (13, 8, 10),
    (14, 8, 3),
    (15, 8, 2),
    (1, 6, 20),
    (2, 6, 0),
    (3, 6, 11),
    (4, 6, 0),
    (5, 6, 9),
    (6, 6, 13),
    (7, 6, 0),
    (8, 6, 2),
    (9, 6, 5),
    (10, 6, 9),
    (11, 6, 0),
    (12, 6, 25),
    (13, 6, 0),
    (14, 6, 0),
    (15, 6, 3),
    (1, 3, 9),
    (2, 3, 0),
    (3, 3, 0),
    (4, 3, 0),
    (5, 3, 20),
    (6, 3, 20),
    (7, 3, 9),
    (8, 3, 4),
    (9, 3, 10),
    (10, 3, 11),
    (11, 3, 1),
    (12, 3, 8),
    (13, 3, 0),
    (14, 3, 0),
    (15, 3, 1),
    (1, 5, 0),
    (2, 5, 1),
    (3, 5, 0),
    (4, 5, 0),
    (5, 5, 28),
    (6, 5, 0),
    (7, 5, 16),
    (8, 5, 3),
    (9, 5, 9),
    (10, 5, 10),
    (11, 5, 0),
    (12, 5, 24),
    (13, 5, 0),
    (14, 5, 0),
    (15, 5, 0),
    (1, 11, 8),
    (2, 11, 7),
    (3, 11, 5),
    (4, 11, 6),
    (5, 11, 11),
    (6, 11, 11),
    (7, 11, 0),
    (8, 11, 1),
    (9, 11, 8),
    (10, 11, 4),
    (11, 11, 3),
    (12, 11, 11),
    (13, 11, 0),
    (14, 11, 16),
    (15, 11, 0),
    (1, 21, 6),
    (2, 21, 6),
    (3, 21, 0),
    (4, 21, 8),
    (5, 21, 0),
    (6, 21, 4),
    (7, 21, 6),
    (8, 21, 0),
    (9, 21, 3),
    (10, 21, 1),
    (11, 21, 10),
    (12, 21, 6),
    (13, 21, 7),
    (14, 21, 10),
    (15, 21, 16),
    (1, 19, 1),
    (2, 19, 26),
    (3, 19, 0),
    (4, 19, 10),
    (5, 19, 2),
    (6, 19, 2),
    (7, 19, 8),
    (8, 19, 0),
    (9, 19, 0),
    (10, 19, 3),
    (11, 19, 0),
    (12, 19, 0),
    (13, 19, 13),
    (14, 19, 9),
    (15, 19, 8),
    (1, 15, 0),
    (2, 15, 20),
    (3, 15, 8),
    (4, 15, 5),
    (5, 15, 3),
    (6, 15, 10),
    (7, 15, 5),
    (8, 15, 0),
    (9, 15, 0),
    (10, 15, 7),
    (11, 15, 12),
    (12, 15, 0),
    (13, 15, 0),
    (14, 15, 0),
    (15, 15, 6),
    (1, 7, 0),
    (2, 7, 4),
    (3, 7, 0),
    (4, 7, 0),
    (5, 7, 8),
    (6, 7, 1),
    (7, 7, 3),
    (8, 7, 7),
    (9, 7, 23),
    (10, 7, 13),
    (11, 7, 0),
    (12, 7, 16),
    (13, 7, 0),
    (14, 7, 0),
    (15, 7, 0),
    (1, 22, 3),
    (2, 22, 8),
    (3, 22, 0),
    (4, 22, 20),
    (5, 22, 0),
    (6, 22, 5),
    (7, 22, 10),
    (8, 22, 0),
    (9, 22, 0),
    (10, 22, 0),
    (11, 22, 4),
    (12, 22, 0),
    (13, 22, 4),
    (14, 22, 20),
    (15, 22, 0),
    (1, 17, 0),
    (2, 17, 9),
    (3, 17, 0),
    (4, 17, 9),
    (5, 17, 0),
    (6, 17, 0),
    (7, 17, 7),
    (8, 17, 0),
    (9, 17, 2),
    (10, 17, 0),
    (11, 17, 16),
    (12, 17, 2),
    (13, 17, 6),
    (14, 17, 6),
    (15, 17, 7),
    (1, 4, 0),
    (2, 4, 0),
    (3, 4, 3),
    (4, 4, 0),
    (5, 4, 6),
    (6, 4, 8),
    (7, 4, 20),
    (8, 4, 0),
    (9, 4, 4),
    (10, 4, 2),
    (11, 4, 0),
    (12, 4, 7),
    (13, 4, 11),
    (14, 4, 2),
    (15, 4, 0),
    (1, 14, 0),
    (2, 14, 0),
    (3, 14, 3),
    (4, 14, 0),
    (5, 14, 5),
    (6, 14, 9),
    (7, 14, 0),
    (8, 14, 0),
    (9, 14, 7),
    (10, 14, 16),
    (11, 14, 0),
    (12, 14, 1),
    (13, 14, 20),
    (14, 14, 0),
    (15, 14, 0),
    (1, 12, 0),
    (2, 12, 2),
    (3, 12, 2),
    (4, 12, 0),
    (5, 12, 0),
    (6, 12, 0),
    (7, 12, 0),
    (8, 12, 0),
    (9, 12, 1),
    (10, 12, 6),
    (11, 12, 5),
    (12, 12, 0),
    (13, 12, 9),
    (14, 12, 11),
    (15, 12, 20),
    (1, 24, 13),
    (2, 24, 0),
    (3, 24, 16),
    (4, 24, 7),
    (5, 24, 0),
    (6, 24, 0),
    (7, 24, 0),
    (8, 24, 0),
    (9, 24, 0),
    (10, 24, 0),
    (11, 24, 0),
    (12, 24, 0),
    (13, 24, 5),
    (14, 24, 13),
    (15, 24, 0),
    (1, 10, 0),
    (2, 10, 0),
    (3, 10, 20),
    (4, 10, 2),
    (5, 10, 0),
    (6, 10, 6),
    (7, 10, 0),
    (8, 10, 0),
    (9, 10, 7),
    (10, 10, 0),
    (11, 10, 13),
    (12, 10, 0),
    (13, 10, 0),
    (14, 10, 0),
    (15, 10, 0),
    (1, 26, 5),
    (2, 26, 11),
    (3, 26, 1),
    (4, 26, 13),
    (5, 26, 1),
    (6, 26, 0),
    (7, 26, 0),
    (8, 26, 0),
    (9, 26, 0),
    (10, 26, 0),
    (11, 26, 0),
    (12, 26, 0),
    (13, 26, 3),
    (14, 26, 1),
    (15, 26, 13),
    (1, 25, 7),
    (2, 25, 0),
    (3, 25, 7),
    (4, 25, 16),
    (5, 25, 0),
    (6, 25, 0),
    (7, 25, 0),
    (8, 25, 0),
    (9, 25, 0),
    (10, 25, 0),
    (11, 25, 0),
    (12, 25, 3),
    (13, 25, 2),
    (14, 25, 0),
    (15, 25, 11),
    (1, 20, 4),
    (2, 20, 16),
    (3, 20, 0),
    (4, 20, 0),
    (5, 20, 0),
    (6, 20, 0),
    (7, 20, 2),
    (8, 20, 0),
    (9, 20, 0),
    (10, 20, 0),
    (11, 20, 6),
    (12, 20, 0),
    (13, 20, 1),
    (14, 20, 8),
    (15, 20, 9),
    (1, 9, 0),
    (2, 9, 0),
    (3, 9, 4),
    (4, 9, 3),
    (5, 9, 0),
    (6, 9, 7),
    (7, 9, 0),
    (8, 9, 6),
    (9, 9, 0),
    (10, 9, 0),
    (11, 9, 0),
    (12, 9, 5),
    (13, 9, 16),
    (14, 9, 4),
    (15, 9, 0),
    (1, 23, 0),
    (2, 23, 0),
    (3, 23, 6),
    (4, 23, 14),
    (5, 23, 0),
    (6, 23, 0),
    (7, 23, 1),
    (8, 23, 0),
    (9, 23, 0),
    (10, 23, 0),
    (11, 23, 5),
    (12, 23, 0),
    (13, 23, 0),
    (14, 23, 5),
    (15, 23, 10),
    (1, 18, 11),
    (2, 18, 10),
    (3, 18, 0),
    (4, 18, 1),
    (5, 18, 0),
    (6, 18, 0),
    (7, 18, 0),
    (8, 18, 0),
    (9, 18, 0),
    (10, 18, 0),
    (11, 18, 7),
    (12, 18, 0),
    (13, 18, 0),
    (14, 18, 3),
    (15, 18, 0),
    (1, 16, 2),
    (2, 16, 0),
    (3, 16, 0),
    (4, 16, 0),
    (5, 16, 4),
    (6, 16, 0),
    (7, 16, 0),
    (8, 16, 0),
    (9, 16, 0),
    (10, 16, 5),
    (11, 16, 0),
    (12, 16, 4),
    (13, 16, 8),
    (14, 16, 0),
    (15, 16, 5);

INSERT INTO points_system (id, category, position, feature_points, sprint_points) VALUES
    (1, 'position', 1, 25, 10),
    (2, 'position', 2, 20, 9),
    (3, 'position', 3, 16, 8),
    (4, 'position', 4, 13, 7),
    (5, 'position', 5, 11, 6),
    (6, 'position', 6, 10, 5),
    (7, 'position', 7, 9, 4),
    (8, 'position', 8, 8, 3),
    (9, 'position', 9, 7, 2),
    (10, 'position', 10, 6, 1),
    (11, 'position', 11, 5, 0),
    (12, 'position', 12, 4, 0),
    (13, 'position', 13, 3, 0),
    (14, 'position', 14, 2, 0),
    (15, 'position', 15, 1, 0),
    (16, 'pole_position', NULL, 3, 0),
    (17, 'fastest_lap', NULL, 1, 0);

-- Akun admin: buat hash di PHP, lalu jalankan INSERT-nya sendiri.
--   php -r "echo password_hash('PASSWORD_ANDA', PASSWORD_DEFAULT);"
-- INSERT INTO admin_users (username, password_hash) VALUES ('admin', '<hasil hash di atas>');
