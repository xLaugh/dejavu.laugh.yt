-- Exécuté par MariaDB au tout premier démarrage, quand la base est encore vide.
CREATE TABLE items (
    id       VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    title    VARCHAR(200) NOT NULL,
    type     ENUM('anime', 'serie', 'film') NOT NULL,
    stars    DECIMAL(2, 1) NOT NULL,
    versions VARCHAR(20) NOT NULL,
    seasons  VARCHAR(300) NOT NULL DEFAULT '',
    image    MEDIUMTEXT NOT NULL,
    added    BIGINT NOT NULL
) CHARACTER SET utf8mb4;

-- Un seul compte : le propriétaire.
CREATE TABLE compte (
    id     TINYINT PRIMARY KEY CHECK (id = 1),
    pseudo VARCHAR(40) NOT NULL,
    hash   VARCHAR(255) NOT NULL,
    photo  MEDIUMTEXT NOT NULL DEFAULT '',
    -- 1 tant que le mot de passe de départ n'a pas été remplacé.
    a_changer TINYINT(1) NOT NULL DEFAULT 0
) CHARACTER SET utf8mb4;

-- Essais de connexion récents, par adresse.
CREATE TABLE essais (
    ip     VARCHAR(45) PRIMARY KEY,
    nombre INT UNSIGNED NOT NULL,
    fin    BIGINT NOT NULL
) CHARACTER SET ascii;
