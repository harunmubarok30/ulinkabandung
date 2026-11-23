<?php

namespace App\Support;

/**
 * Mengurai tag opening_hours OSM hanya bila polanya sederhana (tidak menebak). Hasil null berarti "dilewati":
 * lebih baik jam buka kosong daripada salah. Aturan hari libur nasional (PH) diabaikan karena rancangan
 * tidak memodelkannya. Aturan yang lebih akhir menggantikan yang lebih awal untuk hari yang sama (semantik OSM).
 */
class OsmHoursParser
{
    private const DAYS = ['Mo' => 1, 'Tu' => 2, 'We' => 3, 'Th' => 4, 'Fr' => 5, 'Sa' => 6, 'Su' => 7];

    private const DAY = '(?:Mo|Tu|We|Th|Fr|Sa|Su)';

    private const TIME = '\d{1,2}:\d{2}-\d{1,2}:\d{2}';

    /** @return list<array{0: int, 1: string, 2: string}>|null daftar [weekday ISO, opens HH:MM, closes HH:MM] */
    public static function parse(string $value): ?array
    {
        $value = trim($value);
        if ($value === '24/7') {
            return array_map(fn ($d) => [$d, '00:00', '24:00'], range(1, 7));
        }

        $byDay = [];
        foreach (explode(';', $value) as $rule) {
            $rule = trim($rule);
            if ($rule === '' || preg_match('/^PH\b/', $rule)) {
                continue;
            }
            $rule = (string) preg_replace('/,PH(?=\s)/', '', $rule);

            $t = self::TIME;
            $d = self::DAY;
            if (preg_match("/^(?<d>$d(?:[-,]$d)*)\s+(?<t>$t(?:\s*,\s*$t)*)$/", $rule, $m)) {
                $days = $m['d'];
                $times = $m['t'];
            } elseif (preg_match("/^(?<t>$t(?:\s*,\s*$t)*)$/", $rule, $m)) {
                $days = 'Mo-Su';
                $times = $m['t'];
            } else {
                return null;
            }

            $set = [];
            foreach (explode(',', $days) as $item) {
                if (preg_match('/^(\w\w)-(\w\w)$/', $item, $r)) {
                    for ($i = self::DAYS[$r[1]]; ; $i = ($i % 7) + 1) {
                        $set[] = $i;
                        if ($i === self::DAYS[$r[2]]) {
                            break;
                        }
                    }
                } else {
                    $set[] = self::DAYS[$item];
                }
            }

            $ranges = [];
            foreach (explode(',', $times) as $range) {
                [$open, $close] = explode('-', trim($range));
                [$oh, $om] = array_map('intval', explode(':', $open));
                [$ch, $cm] = array_map('intval', explode(':', $close));
                if ($oh > 23 || $om > 59 || $ch > 24 || $cm > 59 || ($ch === 24 && $cm !== 0)) {
                    return null;
                }
                $o = sprintf('%02d:%02d', $oh, $om);
                $c = sprintf('%02d:%02d', $ch, $cm);
                if ($o !== $c) {
                    $ranges[] = [$o, $c];
                }
            }
            if ($ranges === []) {
                return null;
            }
            foreach ($set as $day) {
                $byDay[$day] = $ranges;
            }
        }

        ksort($byDay);
        $rows = [];
        foreach ($byDay as $day => $ranges) {
            $seen = [];
            foreach ($ranges as [$o, $c]) {
                if (! isset($seen[$o])) {
                    $seen[$o] = true;
                    $rows[] = [$day, $o, $c];
                }
            }
        }

        return $rows === [] ? null : $rows;
    }
}
