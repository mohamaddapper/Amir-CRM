<?php
declare(strict_types=1);

namespace App\Sms;

use App\Support\Helpers;

/** Validates the settings without enabling delivery. */
final class ReminderConfig
{
    public static function parseDays(string $value): array
    {
        $value = Helpers::digits($value);
        $parts = preg_split('/\s*[,،]\s*/u', trim($value));
        if (!$parts || count($parts) > 12) throw new \InvalidArgumentException('حداکثر ۱۲ زمان یادآوری وارد کنید.');
        $days = [];
        foreach ($parts as $part) {
            if (!preg_match('/^(0|[1-9][0-9]{0,2})$/D', $part) || (int)$part > 365) {
                throw new \InvalidArgumentException('زمان‌ها باید عددی بین صفر تا ۳۶۵ باشند.');
            }
            $days[(int)$part] = (int)$part;
        }
        rsort($days, SORT_NUMERIC);
        return $days;
    }

    public static function validateTemplate(string $template): string
    {
        $template = trim($template);
        if ($template === '' || mb_strlen($template, 'UTF-8') > 500) {
            throw new \InvalidArgumentException('متن پیام باید بین ۱ تا ۵۰۰ نویسه باشد.');
        }
        preg_match_all('/\{[^{}]+\}/u', $template, $matches);
        $allowed = ['{مشتری}', '{مخاطب}', '{خدمت}', '{تاریخ_پایان}', '{روز_مانده}', '{دسته}', '{مسئول}'];
        if (array_diff($matches[0], $allowed)) throw new \InvalidArgumentException('یکی از متغیرهای متن پیام ناشناخته است.');
        return $template;
    }

    public static function render(string $template, array $values, string $footer = ''): string
    {
        $message = strtr($template, [
            '{مشتری}' => $values['customer'] ?? '',
            '{مخاطب}' => $values['contact'] ?? '',
            '{خدمت}' => $values['service'] ?? '',
            '{دسته}' => $values['category'] ?? '',
            '{مسئول}' => $values['staff'] ?? '',
            '{تاریخ_پایان}' => !empty($values['end_date']) ? Helpers::faDigits(Helpers::gregorianToJalali($values['end_date'])) : '',
            '{روز_مانده}' => isset($values['days']) ? ($values['days'] === 0 ? 'امروز' : Helpers::faDigits((string)$values['days'])) : '',
        ]);

        $footer = trim($footer);
        if ($footer !== '') {
            $trimmed = rtrim($message);
            // Don't duplicate if message already ends with footer
            if (mb_substr($trimmed, -mb_strlen($footer)) !== $footer) {
                $trimmed .= "\n" . $footer;
            }
            return $trimmed;
        }

        return $message;
    }
}
