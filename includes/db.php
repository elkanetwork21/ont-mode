<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $path = (string)cfg('db.path');
    $dir  = dirname($path);
    if (!is_dir($dir)) @mkdir($dir, 0775, true);

    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA foreign_keys = ON');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            username      TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            role          TEXT NOT NULL DEFAULT 'tech',
            created_at    TEXT NOT NULL
        )
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS profiles (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            name        TEXT NOT NULL,
            vendor      TEXT NOT NULL DEFAULT '',
            model       TEXT NOT NULL DEFAULT '',
            description TEXT NOT NULL DEFAULT '',
            config_json TEXT NOT NULL,
            created_at  TEXT NOT NULL,
            updated_at  TEXT NOT NULL
        )
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS devices (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            name         TEXT NOT NULL,
            customer     TEXT NOT NULL DEFAULT '',
            vendor       TEXT NOT NULL DEFAULT 'ZTE',
            model        TEXT NOT NULL DEFAULT '',
            host         TEXT NOT NULL,
            port         INTEGER NOT NULL DEFAULT 23,
            username     TEXT NOT NULL DEFAULT 'root',
            password     TEXT NOT NULL DEFAULT '',
            profile_id   INTEGER,
            current_mode TEXT NOT NULL DEFAULT '',
            target_mode  TEXT NOT NULL DEFAULT 'epon',
            notes        TEXT NOT NULL DEFAULT '',
            last_status  TEXT NOT NULL DEFAULT '',
            last_job_at  TEXT,
            created_at   TEXT NOT NULL
        )
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS jobs (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            device_id     INTEGER,
            device_label  TEXT NOT NULL,
            host          TEXT NOT NULL DEFAULT '',
            profile_id    INTEGER,
            profile_name  TEXT NOT NULL DEFAULT '',
            action        TEXT NOT NULL DEFAULT 'change',
            target_mode   TEXT NOT NULL DEFAULT '',
            status        TEXT NOT NULL,
            mode_before   TEXT NOT NULL DEFAULT '',
            mode_after    TEXT NOT NULL DEFAULT '',
            verify_ok     INTEGER,
            error         TEXT NOT NULL DEFAULT '',
            transcript    TEXT NOT NULL DEFAULT '',
            user_id       INTEGER,
            started_at    TEXT NOT NULL,
            finished_at   TEXT
        )
    ");

    ont_seed($pdo);
    return $pdo;
}

function db_all(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function db_one(string $sql, array $params = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

function db_exec(string $sql, array $params = []): bool
{
    $st = db()->prepare($sql);
    return $st->execute($params);
}

function db_insert(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql  = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
    $st   = db()->prepare($sql);
    $st->execute(array_values($data));
    return (int)db()->lastInsertId();
}

function db_update(string $table, array $data, string $where, array $whereParams = []): bool
{
    $set = [];
    foreach (array_keys($data) as $c) $set[] = $c . ' = ?';
    $sql = 'UPDATE ' . $table . ' SET ' . implode(', ', $set) . ' WHERE ' . $where;
    $st  = db()->prepare($sql);
    return $st->execute(array_merge(array_values($data), $whereParams));
}

/** Akun & profil bawaan, hanya dibuat saat tabel masih kosong. */
function ont_seed(PDO $pdo): void
{
    if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
        $now = date('Y-m-d H:i:s');
        $st  = $pdo->prepare('INSERT INTO users (username, password_hash, role, created_at) VALUES (?, ?, ?, ?)');
        $st->execute(['admin', password_hash('admin', PASSWORD_DEFAULT), 'admin', $now]);
        $st->execute(['tech', password_hash('tech123', PASSWORD_DEFAULT), 'tech', $now]);
    }

    if ((int)$pdo->query('SELECT COUNT(*) FROM profiles')->fetchColumn() === 0) {
        $now = date('Y-m-d H:i:s');
        $st  = $pdo->prepare('INSERT INTO profiles (name, vendor, model, description, config_json, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)');

        $huawei = [
            'user_prompt'    => '(?i)(user ?name|login)\\s*:',
            'pass_prompt'    => '(?i)password\\s*:',
            'prompt'         => '(?m)(WAP>|SU_WAP>|[#>]|\\$)\\s*$',
            'fail'           => '(?i)(login incorrect|authentication fail|access denied|invalid (user|password)|login failed)',
            'login_timeout'  => 8,
            'read'           => [
                'enabled'    => false,
                'send'       => '',
                'expect'     => '',
                'timeout'    => 6,
                'mode_regex' => '(?i)\\b(gpon|epon|xpon)\\b',
            ],
            'steps'          => [
                [
                    'label'    => 'Contoh (nonaktif): naik ke mode super',
                    'send'     => 'su',
                    'expect'   => '(?i)(SU_WAP>|password\\s*:|[#>]\\s*$)',
                    'timeout'  => 6,
                    'critical' => true,
                    'enabled'  => false,
                ],
            ],
            'reboot'         => ['enabled' => false, 'send' => 'reboot', 'expect' => '', 'timeout' => 5],
            'verify'         => [
                'enabled'    => false,
                'send'       => '',
                'expect'     => '',
                'timeout'    => 8,
                'mode_regex' => '(?i)\\b(gpon|epon|xpon)\\b',
            ],
            'reconnect_wait' => 90,
        ];

        $zte = [
            'user_prompt'    => '(?i)(user ?name|login)\\s*:',
            'pass_prompt'    => '(?i)password\\s*:',
            'prompt'         => '(?m)([#>]|\\$)\\s*$',
            'fail'           => '(?i)(login incorrect|authentication fail|access denied|invalid (user|password)|login failed)',
            'login_timeout'  => 8,
            'read'           => [
                'enabled'    => false,
                'send'       => '',
                'expect'     => '',
                'timeout'    => 6,
                'mode_regex' => '(?i)\\b(gpon|epon|xpon)\\b',
            ],
            'steps'          => [
                [
                    'label'    => 'Contoh (nonaktif): cek mode PON',
                    'send'     => 'show pon mode',
                    'expect'   => '(?i)(gpon|epon|xpon|[#>]\\s*$)',
                    'timeout'  => 6,
                    'critical' => false,
                    'enabled'  => false,
                ],
            ],
            'reboot'         => ['enabled' => false, 'send' => 'reboot', 'expect' => '', 'timeout' => 5],
            'verify'         => [
                'enabled'    => false,
                'send'       => '',
                'expect'     => '',
                'timeout'    => 8,
                'mode_regex' => '(?i)\\b(gpon|epon|xpon)\\b',
            ],
            'reconnect_wait' => 90,
        ];

        $fiberhome = [
            'user_prompt'    => '(?i)(user ?name|login)\s*:',
            'pass_prompt'    => '(?i)password\s*:',
            'prompt'         => '(?m)([#>]|\\$)\\s*$',
            'fail'           => '(?i)(login incorrect|authentication fail|access denied|invalid (user|password)|login failed)',
            'login_timeout'  => 8,
            'read'           => [
                'enabled'    => false,
                'send'       => '',
                'expect'     => '',
                'timeout'    => 6,
                'mode_regex' => '(?i)\\b(gpon|epon|xpon)\\b',
            ],
            'steps'          => [
                [
                    'label'    => 'Contoh (nonaktif): cek mode PON',
                    'send'     => 'show pon mode',
                    'expect'   => '(?i)(gpon|epon|xpon|[#>]\\s*$)',
                    'timeout'  => 6,
                    'critical' => false,
                    'enabled'  => false,
                ],
            ],
            'reboot'         => ['enabled' => false, 'send' => 'reboot', 'expect' => '', 'timeout' => 5],
            'verify'         => [
                'enabled'    => false,
                'send'       => '',
                'expect'     => '',
                'timeout'    => 8,
                'mode_regex' => '(?i)\\b(gpon|epon|xpon)\\b',
            ],
            'reconnect_wait' => 90,
        ];

        $st->execute(['Huawei — default (root)', 'Huawei', 'HG8245H / HG8310M / HG8245A', 'Prompt login Huawei. Langkah ubah mode masih nonaktif: isi perintah yang sesuai firmware ONT Anda.', json_encode($huawei, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), $now, $now]);
        $st->execute(['ZTE — default (root)', 'ZTE', 'F660 / F609 / F670L', 'Prompt login ZTE. Langkah ubah mode masih nonaktif: isi perintah yang sesuai firmware ONT Anda.', json_encode($zte, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), $now, $now]);
        $st->execute(['FiberHome — default (root)', 'FiberHome', 'AN5506-04 / AN5506-02 / HG6245D', 'Prompt login FiberHome. Langkah ubah mode masih nonaktif: isi perintah yang sesuai firmware ONT Anda.', json_encode($fiberhome, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), $now, $now]);
    }
}
