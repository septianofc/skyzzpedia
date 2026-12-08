<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Server-Side Multi-Signal Risk Scoring & Policy Decision Engine
 * Combines application identity, APK signature cross-checks, Play Integrity verdicts,
 * hooking/debugging signals, and environment indicators into deterministic decisions:
 *   allow | warn | extra_verify | limit_sensitive | block
 */
class RiskScoringEngine
{
    private const SEVERITY_RANK = [
        'allow' => 0,
        'warn' => 1,
        'extra_verify' => 2,
        'limit_sensitive' => 3,
        'block' => 4,
    ];

    /** Map legacy admin dropdown actions (allow|warn|extra_verify|limit_trx|block_login) to canonical decisions */
    public static function normalizeDecision(string $policy): string
    {
        return match (strtolower(trim($policy))) {
            'block', 'block_login' => 'block',
            'limit', 'limit_trx', 'limit_sensitive' => 'limit_sensitive',
            'extra_verify' => 'extra_verify',
            'warn' => 'warn',
            default => 'allow',
        };
    }

    /** Map canonical decisions back to legacy action strings for APK backward compatibility */
    public static function toLegacyAction(string $decision): string
    {
        return match ($decision) {
            'block' => 'block_login',
            'limit_sensitive' => 'limit_trx',
            'extra_verify' => 'extra_verify',
            'warn' => 'warn',
            default => 'allow',
        };
    }

    /**
     * Evaluate normalized threat signals against admin settings & thresholds.
     *
     * @param array<string, bool> $activeSignals
     * @param array<string, string> $settings
     */
    public static function assess(array $activeSignals, array $settings, string $context = 'general'): array
    {
        $limitThreshold = max(20, min(95, (int)($settings['risk_score_limit_threshold'] ?? 50)));
        $blockThreshold = max($limitThreshold + 10, min(100, (int)($settings['risk_score_block_threshold'] ?? 80)));

        $policyRoot = (string)($settings['risk_policy_root'] ?? 'block_login');
        $policyDevMode = (string)($settings['risk_policy_dev_mode'] ?? 'block_login');
        $policyDebugger = (string)($settings['risk_policy_debugger'] ?? 'block_login');
        $policyTamper = (string)($settings['risk_policy_tamper'] ?? 'block_login');
        $policyVpn = (string)($settings['risk_policy_vpn'] ?? 'block_login');
        $policyMitm = (string)($settings['risk_policy_mitm_cert'] ?? 'block_login');
        $policyEmulator = (string)($settings['risk_policy_emulator'] ?? 'warn');
        $policyPlay = (string)($settings['risk_policy_play_integrity'] ?? 'warn');
        $requirePlayStore = ($settings['require_play_store_install'] ?? '0') === '1';

        $weights = [
            'identity_mismatch' => 100,
            'signature_mismatch' => 100,
            'signature_missing' => 100,
            'signature_spoofed' => 100,
            'apk_cloned' => 100,
            'mitm_sniffer' => 95,
            'hooking_mod' => 90,
            'play_integrity_invalid' => 85,
            'play_integrity_replayed' => 85,
            'play_integrity_unrecognized' => 85,
            'play_integrity_expired' => 85,
            'debugger' => 75,
            'root' => 65,
            'dev_mode' => 65,
            'vpn_proxy' => 65,
            'play_integrity_missing' => 60,
            'play_integrity_fail' => 60,
            'non_play_store' => 30,
            'play_integrity_unavailable' => 25,
            'emulator' => 25,
        ];

        $policyMap = [
            'identity_mismatch' => 'block_login',
            'signature_mismatch' => 'block_login',
            'signature_missing' => 'block_login',
            'signature_spoofed' => 'block_login',
            'apk_cloned' => 'block_login',
            'mitm_sniffer' => $policyMitm,
            'hooking_mod' => $policyTamper,
            'play_integrity_invalid' => 'block_login',
            'play_integrity_replayed' => 'block_login',
            'play_integrity_unrecognized' => 'block_login',
            'play_integrity_expired' => 'block_login',
            'debugger' => $policyDebugger,
            'root' => $policyRoot,
            'dev_mode' => $policyDevMode,
            'vpn_proxy' => $policyVpn,
            'play_integrity_missing' => $policyPlay === 'allow' ? 'extra_verify' : $policyPlay,
            'play_integrity_fail' => $policyPlay,
            'non_play_store' => $requirePlayStore ? 'block_login' : ($policyPlay === 'block_login' ? 'limit_trx' : $policyPlay),
            'play_integrity_unavailable' => 'warn',
            'emulator' => $policyEmulator,
        ];

        $score = 0;
        $triggers = [];
        $breakdown = [];
        $decision = 'allow';

        foreach ($activeSignals as $signal => $isActive) {
            if (!$isActive) {
                continue;
            }
            $baseWeight = $weights[$signal] ?? 20;
            $rawPolicy = $policyMap[$signal] ?? 'warn';
            $sigDecision = self::normalizeDecision($rawPolicy);

            // If admin explicitly downgraded a configurable non-identity signal to warn/allow, scale contribution
            $effectiveWeight = $baseWeight;
            if (!in_array($signal, ['identity_mismatch', 'signature_mismatch', 'signature_missing', 'signature_spoofed', 'apk_cloned'], true)) {
                if ($sigDecision === 'allow') {
                    $effectiveWeight = 0;
                } elseif ($sigDecision === 'warn' && $baseWeight > 30) {
                    $effectiveWeight = 25;
                } elseif ($sigDecision === 'extra_verify' && $baseWeight > 45) {
                    $effectiveWeight = 45;
                }
            }

            if ($sigDecision === 'allow' && $effectiveWeight === 0) {
                continue;
            }

            $score += $effectiveWeight;
            $triggers[$signal] = self::toLegacyAction($sigDecision);
            $breakdown[$signal] = $effectiveWeight;
            if ((self::SEVERITY_RANK[$sigDecision] ?? 0) > (self::SEVERITY_RANK[$decision] ?? 0)) {
                $decision = $sigDecision;
            }
        }

        $score = min(100, $score);

        // Cumulative multi-signal threshold escalation
        if ($score >= $blockThreshold && (self::SEVERITY_RANK[$decision] ?? 0) < self::SEVERITY_RANK['block']) {
            $decision = 'block';
        } elseif ($score >= $limitThreshold && (self::SEVERITY_RANK[$decision] ?? 0) < self::SEVERITY_RANK['limit_sensitive']) {
            $decision = 'limit_sensitive';
        }

        $riskLevel = match (true) {
            $score >= 80 || $decision === 'block' => 'critical',
            $score >= 50 || $decision === 'limit_sensitive' => 'high',
            $score >= 25 || $decision !== 'allow' => 'medium',
            default => 'low',
        };

        $msg = '';
        if ($decision === 'block') {
            $msg = 'Akses aplikasi ditolak oleh sistem keamanan Skyzz Pedia (' . implode(', ', array_keys($triggers)) . '). Pastikan menggunakan APK resmi tanpa modifikasi, root, hooking, VPN, atau sertifikat MITM.';
        } elseif ($decision !== 'allow') {
            $msg = 'Peringatan keamanan terdeteksi (' . implode(', ', array_keys($triggers)) . ', skor risiko ' . $score . '/100).';
        }

        return [
            'risk_score' => $score,
            'risk_level' => $riskLevel,
            'decision' => $decision,
            'action' => self::toLegacyAction($decision),
            'triggers' => $triggers,
            'score_breakdown' => $breakdown,
            'context' => $context,
            'message' => $msg,
        ];
    }
}
