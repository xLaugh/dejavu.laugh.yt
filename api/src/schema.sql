-- Tables du site. Exécuté à chaque démarrage par bin/migrer.php : tout est « IF NOT EXISTS ».
-- Modifier une table existante : ajouter la mise à niveau dans bin/migrer.php.
CREATE TABLE IF NOT EXISTS users (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- Unique sans tenir compte des majuscules ni des accents : personne n'imite le pseudo d'un autre.
    pseudo     VARCHAR(40) NOT NULL UNIQUE,
    hash       VARCHAR(255) NOT NULL,
    photo      MEDIUMTEXT NOT NULL DEFAULT '',
    visibility ENUM('public', 'amis', 'prive') NOT NULL DEFAULT 'amis',
    -- 1 tant qu'un mot de passe provisoire n'a pas été remplacé.
    a_changer  TINYINT(1) NOT NULL DEFAULT 0,
    admin      TINYINT(1) NOT NULL DEFAULT 0,
    created    BIGINT NOT NULL DEFAULT 0
) CHARACTER SET utf8mb4;

CREATE TABLE IF NOT EXISTS items (
    user_id  INT UNSIGNED NOT NULL,
    id       VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    title    VARCHAR(200) NOT NULL,
    type     ENUM('anime', 'serie', 'film') NOT NULL,
    stars    DECIMAL(2, 1) NOT NULL,
    versions VARCHAR(20) NOT NULL,
    seasons  VARCHAR(300) NOT NULL DEFAULT '',
    image    MEDIUMTEXT NOT NULL,
    added    BIGINT NOT NULL,
    -- L'identifiant est choisi par le navigateur : il n'est unique que pour son propriétaire.
    PRIMARY KEY (user_id, id),
    CONSTRAINT items_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) CHARACTER SET utf8mb4;

-- Demandes d'ami, amitiés et blocages. « de » est celui qui a agi.
CREATE TABLE IF NOT EXISTS liens (
    de   INT UNSIGNED NOT NULL,
    vers INT UNSIGNED NOT NULL,
    etat ENUM('demande', 'ami', 'bloque') NOT NULL,
    PRIMARY KEY (de, vers),
    KEY (vers),
    FOREIGN KEY (de) REFERENCES users (id) ON DELETE CASCADE,
    FOREIGN KEY (vers) REFERENCES users (id) ON DELETE CASCADE
);

-- Codes d'inscription pas encore utilisés.
CREATE TABLE IF NOT EXISTS invitations (
    code   CHAR(12) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    expire BIGINT NOT NULL
);

-- Essais récents (connexion, inscription), pour freiner les attaques.
CREATE TABLE IF NOT EXISTS essais (
    cle    VARCHAR(100) PRIMARY KEY,
    nombre INT UNSIGNED NOT NULL,
    fin    BIGINT NOT NULL
) CHARACTER SET ascii;
