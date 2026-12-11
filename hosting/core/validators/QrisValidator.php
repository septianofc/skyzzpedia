<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — EMVCo QRIS String & CRC-16/CCITT-FALSE Validator
 */
class QrisValidator
{
    public static function computeCrc16(string $payload): string
    {
        $crc = 0xFFFF;
        $len = strlen($payload);
        for ($i = 0; $i < $len; $i++) {
            $crc ^= (ord($payload[$i]) << 8);
            for ($b = 0; $b < 8; $b++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }
        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    public static function validateEmvString(string $qrString): array
    {
        $clean = trim($qrString);
        if (strlen($clean) < 24 || !str_starts_with($clean, '000201')) {
            return ['ok' => false, 'message' => 'Format string QRIS tidak dikenali.'];
        }
        $crcPos = strrpos($clean, '6304');
        if ($crcPos === false || $crcPos + 8 !== strlen($clean)) {
            return ['ok' => false, 'message' => 'Checksum CRC QRIS tidak valid.'];
        }
        $bodyWithTag = substr($clean, 0, $crcPos + 4);
        $givenCrc = strtoupper(substr($clean, $crcPos + 4, 4));
        $expectedCrc = self::computeCrc16($bodyWithTag);
        if (!hash_equals($expectedCrc, $givenCrc)) {
            return ['ok' => false, 'message' => 'Checksum CRC QRIS tidak cocok.'];
        }
        return ['ok' => true, 'crc' => $expectedCrc];
    }

    public static function parseTlv(string $raw): array
    {
        $tags = [];
        $pos = 0;
        $len = strlen($raw);
        while ($pos + 4 <= $len) {
            $tag = substr($raw, $pos, 2);
            $valLenStr = substr($raw, $pos + 2, 2);
            if (!ctype_digit($valLenStr)) {
                break;
            }
            $valLen = (int)$valLenStr;
            $pos += 4;
            if ($pos + $valLen > $len) {
                break;
            }
            $tags[$tag] = substr($raw, $pos, $valLen);
            $pos += $valLen;
        }
        return $tags;
    }
}
