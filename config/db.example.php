<?php

// Copier ce fichier en db.php et renseigner vos propres valeurs
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', 'votre_mot_de_passe');
define('DB_NAME', 'nom_de_votre_base');

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    exit('Erreur de connexion à la base de données.');
}
