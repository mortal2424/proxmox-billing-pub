<?php
/** Inspect only schema metadata; never rewrite stored message text in application code. */
function telegramConversationUnicodeSchema(PDO $pdo, bool $apply = false): array
{
    $query = $pdo->query("SELECT CHARACTER_SET_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='telegram_conversations'
        AND CHARACTER_SET_NAME IS NOT NULL");
    $charsets = $query->fetchAll(PDO::FETCH_COLUMN);
    if (!$charsets) return ['exists'=>false,'ready'=>true,'changed'=>false];
    $tableCollation = $pdo->query("SELECT TABLE_COLLATION FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='telegram_conversations'")->fetchColumn();
    $ready = count(array_filter($charsets, static fn($charset) => $charset !== 'utf8mb4')) === 0
        && str_starts_with((string)$tableCollation, 'utf8mb4_');
    if ($ready || !$apply) return ['exists'=>true,'ready'=>$ready,'changed'=>false];
    // MySQL serializes concurrent writes while this table's character set is converted.
    $pdo->exec('SET SESSION lock_wait_timeout=15');
    $pdo->exec('ALTER TABLE telegram_conversations CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $verified = telegramConversationUnicodeSchema($pdo);
    if (!$verified['ready']) throw new RuntimeException('Telegram utf8mb4 schema verification failed');
    return ['exists'=>true,'ready'=>true,'changed'=>true];
}
