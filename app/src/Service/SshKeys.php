<?php
declare(strict_types=1);
namespace Fpanel\Service;

/** SSH keys stored in /root/.ssh/authorized_keys via the root helper. */
final class SshKeys
{
    private const HELPER = '/usr/local/sbin/fpanel-sshkeys';

    public static function available(): bool
    {
        return is_executable(self::HELPER);
    }

    /** @return array<int,array{line:int,type:string,blob:string,comment:string,raw:string}> */
    public static function listing(): array
    {
        if (!self::available()) {
            return [];
        }
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' list 2>/dev/null', $out);
        $keys = [];
        foreach ($out as $row) {
            if (!str_contains($row, "\t")) {
                continue;
            }
            [$line, $raw] = explode("\t", $row, 2);
            $parts = preg_split('/\s+/', trim($raw), 3) ?: [];
            $keys[] = [
                'line' => (int)$line,
                'type' => (string)($parts[0] ?? ''),
                'blob' => (string)($parts[1] ?? ''),
                'comment' => (string)($parts[2] ?? ''),
                'raw' => trim($raw),
            ];
        }
        return $keys;
    }

    /** @return array{ok:bool,error?:?string} */
    public static function add(string $key): array
    {
        if (!self::available()) {
            return ['ok' => false, 'error' => 'SSH key helper is not installed.'];
        }
        $key = trim($key);
        if ($key === '' || str_contains($key, "\n") || str_contains($key, "\r")) {
            return ['ok' => false, 'error' => 'Paste a single OpenSSH public key line.'];
        }
        if (!preg_match('/^(ssh-(rsa|dss|ed25519)|ecdsa-sha2-nistp(256|384|521)|sk-(ssh-ed25519|ecdsa-sha2-nistp256)@openssh\.com) [A-Za-z0-9+\/]+=?( .*)?$/', $key)) {
            return ['ok' => false, 'error' => 'That does not look like an OpenSSH public key (ssh-ed25519 / ssh-rsa / ecdsa-...).'];
        }
        $cmd = ['sudo', '-n', self::HELPER, 'add'];
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            return ['ok' => false, 'error' => 'Could not run the SSH key helper.'];
        }
        fwrite($pipes[0], $key . "\n");
        fclose($pipes[0]);
        $out = trim((string)stream_get_contents($pipes[1]));
        $err = trim((string)stream_get_contents($pipes[2]));
        fclose($pipes[1]); fclose($pipes[2]);
        $rc = proc_close($proc);
        return $rc === 0 ? ['ok' => true, 'error' => null]
            : ['ok' => false, 'error' => $err !== '' ? $err : ($out !== '' ? $out : 'Failed to add SSH key.')];
    }

    /** @return array{ok:bool,error?:?string} */
    public static function remove(int $line): array
    {
        if (!self::available()) {
            return ['ok' => false, 'error' => 'SSH key helper is not installed.'];
        }
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' remove ' . (int)$line . ' 2>&1', $out, $rc);
        return $rc === 0 ? ['ok' => true, 'error' => null]
            : ['ok' => false, 'error' => trim(implode(' ', $out)) ?: 'Failed to remove SSH key.'];
    }
}
