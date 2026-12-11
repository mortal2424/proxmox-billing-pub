<?php
/** Reconstruct only known bot template decorations, leaving stored history untouched. */
function telegramLegacyMessageDisplay(string $text, string $type): string
{
    if ($type !== 'bot' || !str_contains($text, '?')) return $text;
    $marker = '\\?(?:\\x{FE0F})?';
    if (preg_match('/^'.$marker.' Управление виртуальной машиной #[0-9]+\R/u', $text)
        && preg_match('/^'.$marker.' ID: [0-9]+$/mu', $text)
        && preg_match('/^'.$marker.' CPU: /mu', $text)
        && preg_match('/^'.$marker.' RAM: /mu', $text)) {
        $text = preg_replace('/^'.$marker.' (?=Управление виртуальной машиной #)/u', '🖥 ', $text);
        $text = preg_replace('/^'.$marker.' (?=(?:ID|Имя|Тариф|Нода|IP|CPU|RAM|Диск|Статус): )/mu', '🔹 ', $text);
        $text = preg_replace_callback('/^(🔹 Статус: )'.$marker.' (running|stopped|suspended)$/mu',
            static fn($match) => $match[1].($match[2] === 'running' ? '🟢' : '🔴').' '.$match[2], $text);
        return $text;
    }
    if (preg_match('/^'.$marker.' Ваши виртуальные машины \(стр\. [0-9]+ из [0-9]+\):\R/u', $text)
        && str_contains($text, 'VMID: ') && str_contains($text, 'RAM: ')) {
        $text = preg_replace('/^'.$marker.' (?=Ваши виртуальные машины)/u', '🖥 ', $text);
        foreach (['Тариф'=>'📋','VMID'=>'🆔','IP'=>'📍','CPU'=>'⚙️','RAM'=>'🧠','SSD'=>'💾','Статус'=>'🔌'] as $label=>$icon) {
            $text = preg_replace('/^'.$marker.' (?='.preg_quote($label,'/').': )/mu', $icon.' ', $text);
        }
        // Each hostname's lost status marker is recoverable from that same block's explicit status.
        $text = preg_replace_callback('/^'.$marker.' ([^\r\n]+)\R((?:(?!^'.$marker.' ).*\R)*?🔌 Статус: (running|stopped|suspended)(?:\R|$))/mu',
            static fn($match) => ($match[3]==='running'?'🟢':'🔴').' '.$match[1]."\n".$match[2], $text);
        return $text;
    }
    return $text;
}
function telegramConversationDisplayMessages(array $messages): array
{
    foreach ($messages as &$message) {
        $message['message_text'] = telegramLegacyMessageDisplay((string)($message['message_text'] ?? ''), (string)($message['message_type'] ?? ''));
    }
    unset($message);
    return $messages;
}
