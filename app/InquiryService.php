<?php
declare(strict_types=1);

namespace Araye;

use PDO;

final class InquiryService {
    private PDO $db;

    public function __construct(PDO $db) { $this->db = $db; }

    /**
     * Validate a public inquiry. Attachments are DISABLED until secure server storage is complete.
     * Returns ['ok'=>bool,'error'=>?string,'field'=>?string].
     */
    public static function validate(array $b): array {
        $name = trim((string)($b['name'] ?? ''));
        $email = trim((string)($b['email'] ?? ''));
        $phone = trim((string)($b['phone'] ?? ''));
        $lang = in_array(($b['lang'] ?? 'fa'), ['fa','en','ar'], true) ? $b['lang'] : 'fa';

        if ($name === '' || mb_strlen($name) > 200) return ['ok'=>false,'error'=>'name_required','field'=>'name'];
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok'=>false,'error'=>'email_invalid','field'=>'email'];
        if ($phone !== '') {
            $digits = self::digitsOnly($phone);
            if (strlen($digits) < 8 || strlen($digits) > 20) return ['ok'=>false,'error'=>'phone_invalid','field'=>'phone'];
        }
        foreach (['company','industry','service','material','quantity','delivery','dimensions','message','source_url'] as $k) {
            if (isset($b[$k]) && mb_strlen((string)$b[$k]) > 10000) return ['ok'=>false,'error'=>'too_long','field'=>$k];
        }
        // Attachments disabled.
        if (!empty($b['drawings']) || !empty($_FILES)) return ['ok'=>false,'error'=>'attachments_disabled','field'=>'drawings'];
        return ['ok'=>true,'lang'=>$lang];
    }

    public static function digitsOnly(string $s): string {
        $fa = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
        $ar = ['٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
        $s = str_replace($fa, array_map('strval', range(0,9)), $s);
        $s = str_replace($ar, array_map('strval', range(0,9)), $s);
        return preg_replace('/[^0-9]/', '', $s) ?? '';
    }

    public function store(array $b, string $ip = '', string $userAgent = ''): int {
        $v = self::validate($b);
        if (!$v['ok']) throw new \InvalidArgumentException($v['error'] ?? 'invalid');
        $lang = $v['lang'];
        $stmt = $this->db->prepare(
            'INSERT INTO inquiries
              (name,company,email,phone,industry,service,material,quantity,delivery,dimensions,message,lang,status,source_url,ip,user_agent,created_at,updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())'
        );
        $stmt->execute([
            mb_substr(trim((string)$b['name']), 0, 200),
            self::nullable($b['company'] ?? null, 200),
            self::nullable(trim((string)($b['email'] ?? '')), 190),
            self::nullable(trim((string)($b['phone'] ?? '')), 60),
            self::nullable($b['industry'] ?? null, 190),
            self::nullable($b['service'] ?? null, 190),
            self::nullable($b['material'] ?? null, 190),
            self::nullable($b['quantity'] ?? null, 190),
            self::nullable($b['delivery'] ?? null, 190),
            self::nullable($b['dimensions'] ?? null, 190),
            self::nullable($b['message'] ?? null, 10000),
            $lang,
            'new',
            self::nullable($b['source_url'] ?? null, 1000),
            mb_substr($ip, 0, 45),
            mb_substr($userAgent, 0, 500),
        ]);
        return (int)$this->db->lastInsertId();
    }

    private static function nullable(mixed $v, int $max): ?string {
        if ($v === null) return null; $s = trim((string)$v); if ($s === '') return null; return mb_substr($s, 0, $max);
    }
}
