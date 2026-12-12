<?php

const DEFAULT_PANEL_NAME = 'HomeVlad Cloud';

function panelAppearance(?PDO $connection = null): array
{
    static $settings;
    if ($settings !== null) {
        return $settings;
    }

    $defaults = ['name' => DEFAULT_PANEL_NAME, 'allow_layout_switch' => true];
    if ($connection === null && !is_file(__DIR__ . '/config.php')) {
        return $defaults;
    }
    try {
        if ($connection === null) {
            require_once __DIR__ . '/db.php';
            $connection = (new Database())->getConnection();
        }
        $row = $connection->query('SELECT name, allow_layout_switch FROM panel_appearance WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        return $settings = $row ? ['name' => $row['name'], 'allow_layout_switch' => (bool) $row['allow_layout_switch']] : $defaults;
    } catch (PDOException $e) {
        if ((int) ($e->errorInfo[1] ?? 0) !== 1146) {
            error_log('Could not load panel appearance: ' . $e->getMessage());
        }
    } catch (Exception $e) {
        error_log('Could not connect for panel appearance: ' . $e->getMessage());
    }

    return $settings = $defaults;
}

function panelNameHtml(): string
{
    return htmlspecialchars(panelAppearance()['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function customerUsesNewLayout(array $appearance, mixed $preference): bool
{
    return !$appearance['allow_layout_switch'] || $preference !== 'classic';
}

function savePanelAppearance(PDO $pdo, mixed $name, bool $allowLayoutSwitch): void
{
    if (!is_string($name) || !mb_check_encoding($name, 'UTF-8') || preg_match('/[\\p{Cc}\\p{Cf}]/u', $name)) {
        throw new InvalidArgumentException('Укажите корректное название панели.');
    }
    $name = trim($name);
    if ($name === '' || mb_strlen($name, 'UTF-8') > 60) {
        throw new InvalidArgumentException('Название панели должно содержать от 1 до 60 символов.');
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS panel_appearance (
        id TINYINT PRIMARY KEY,
        name VARCHAR(60) NOT NULL,
        allow_layout_switch TINYINT(1) NOT NULL DEFAULT 1
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $statement = $pdo->prepare('INSERT INTO panel_appearance (id, name, allow_layout_switch) VALUES (1, ?, ?)
        ON DUPLICATE KEY UPDATE name = VALUES(name), allow_layout_switch = VALUES(allow_layout_switch)');
    $statement->execute([$name, (int) $allowLayoutSwitch]);
}
