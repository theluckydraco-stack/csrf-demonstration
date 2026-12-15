<?php
declare(strict_types=1);

$directory = __DIR__ . '/data';
if (!is_dir($directory) && !mkdir($directory, 0700)) {
    fwrite(STDERR, "Could not create the data directory.\n");
    exit(1);
}
$db = new PDO('sqlite:' . $directory . '/demo.sqlite');
$db->exec('CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY,
    username TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    notification_email TEXT NOT NULL
)');
$seed = $db->prepare('INSERT INTO users (username, password_hash, notification_email)
    VALUES (?, ?, ?) ON CONFLICT(username) DO NOTHING');
$seed->execute(['alice', password_hash('LabOnly-47!', PASSWORD_DEFAULT), 'alice@example.test']);
echo "Demo database ready.\n";
