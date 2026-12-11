-- РГР 1. Сайт города: камеры наблюдения (Хабаровск)
-- Автор: Губченко Андрей Павлович
-- 01_schema.sql — структура базы данных
-- Скрипт выполняется MySQL при первом создании тома внутри базы gubchenko_city_cameras,
-- поэтому CREATE DATABASE здесь не нужен.

SET NAMES utf8mb4;

-- 1. Пользователи
CREATE TABLE gubchenko_users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_username (username)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- 2. Районы города
CREATE TABLE gubchenko_districts (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    description TEXT NULL,
    UNIQUE KEY uq_districts_name (name)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- 3. Категории камер
CREATE TABLE gubchenko_categories (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    slug        VARCHAR(100) NOT NULL,
    description TEXT NULL,
    UNIQUE KEY uq_categories_name (name),
    UNIQUE KEY uq_categories_slug (slug)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- 4. Камеры наблюдения (основная сущность)
CREATE TABLE gubchenko_cameras (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(255) NOT NULL,
    address     VARCHAR(255) NOT NULL,
    latitude    DECIMAL(9,6) NULL,
    longitude   DECIMAL(9,6) NULL,
    district_id INT NOT NULL,
    status      ENUM('active', 'maintenance', 'offline') NOT NULL DEFAULT 'active',
    camera_type ENUM('dome', 'bullet', 'ptz') NOT NULL DEFAULT 'dome',
    resolution  VARCHAR(20) NULL,
    installed_at DATE NULL,
    is_public   TINYINT(1) NOT NULL DEFAULT 1,
    stream_url  VARCHAR(500) NULL,
    description TEXT NULL,
    created_by  INT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    KEY idx_cameras_district_id (district_id),
    KEY idx_cameras_status (status),
    KEY idx_cameras_title (title),
    KEY idx_cameras_created_by (created_by),

    CONSTRAINT chk_cameras_latitude  CHECK (latitude  IS NULL OR (latitude  BETWEEN -90  AND 90)),
    CONSTRAINT chk_cameras_longitude CHECK (longitude IS NULL OR (longitude BETWEEN -180 AND 180)),
    CONSTRAINT chk_cameras_is_public CHECK (is_public IN (0, 1)),

    CONSTRAINT fk_cameras_district
        FOREIGN KEY (district_id) REFERENCES gubchenko_districts (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_cameras_created_by
        FOREIGN KEY (created_by) REFERENCES gubchenko_users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- 5. Связь многие ко многим: камеры <-> категории
CREATE TABLE gubchenko_camera_categories (
    camera_id   INT NOT NULL,
    category_id INT NOT NULL,
    PRIMARY KEY (camera_id, category_id),
    KEY idx_camera_categories_category_id (category_id),

    CONSTRAINT fk_camera_categories_camera
        FOREIGN KEY (camera_id) REFERENCES gubchenko_cameras (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_camera_categories_category
        FOREIGN KEY (category_id) REFERENCES gubchenko_categories (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- 6. Избранные камеры пользователей (связь многие ко многим: пользователи <-> камеры)
--    Для будущей роли зарегистрированного пользователя (приоритет 2)
CREATE TABLE gubchenko_favorites (
    user_id    INT NOT NULL,
    camera_id  INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, camera_id),
    KEY idx_favorites_camera_id (camera_id),

    CONSTRAINT fk_favorites_user
        FOREIGN KEY (user_id) REFERENCES gubchenko_users (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_favorites_camera
        FOREIGN KEY (camera_id) REFERENCES gubchenko_cameras (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
