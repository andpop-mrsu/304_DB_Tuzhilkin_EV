<?php

declare(strict_types=1);

function getDb(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dbPath = __DIR__ . '/../data/clinic.db';
    if (!file_exists($dbPath)) {
        throw new RuntimeException('Файл базы данных не найден: ' . $dbPath);
    }

    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    return $pdo;
}

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * Computes available appointment slots for a given doctor and service duration.
 *
 * @return array<int, array{start: string, end: string, label: string}>
 */
function getAvailableSlots(PDO $pdo, int $doctorId, int $durationMinutes): array
{
    $schedulesStmt = $pdo->prepare(
        'SELECT work_date, start_time, end_time
         FROM doctor_schedules
         WHERE doctor_id = :doctor_id
         ORDER BY work_date, start_time'
    );
    $schedulesStmt->execute([':doctor_id' => $doctorId]);
    $schedules = $schedulesStmt->fetchAll();

    $appointmentsStmt = $pdo->prepare(
        "SELECT start_time, end_time
         FROM appointments
         WHERE doctor_id = :doctor_id
           AND status IN ('scheduled', 'completed')"
    );
    $appointmentsStmt->execute([':doctor_id' => $doctorId]);
    $booked = $appointmentsStmt->fetchAll();

    $bookedIntervals = [];
    foreach ($booked as $item) {
        $bStart = strtotime((string) $item['start_time']);
        $bEnd = strtotime((string) $item['end_time']);
        if ($bStart !== false && $bEnd !== false && $bEnd > $bStart) {
            $bookedIntervals[] = [$bStart, $bEnd];
        }
    }

    $slots = [];
    $durationSeconds = $durationMinutes * 60;
    $stepSeconds = 30 * 60;

    foreach ($schedules as $schedule) {
        $shiftStart = strtotime($schedule['work_date'] . ' ' . $schedule['start_time']);
        $shiftEnd = strtotime($schedule['work_date'] . ' ' . $schedule['end_time']);

        if ($shiftStart === false || $shiftEnd === false || $shiftEnd <= $shiftStart) {
            continue;
        }

        for ($slotStart = $shiftStart; $slotStart + $durationSeconds <= $shiftEnd; $slotStart += $stepSeconds) {
            $slotEnd = $slotStart + $durationSeconds;
            $overlaps = false;

            foreach ($bookedIntervals as [$bStart, $bEnd]) {
                if ($slotStart < $bEnd && $slotEnd > $bStart) {
                    $overlaps = true;
                    break;
                }
            }

            if (!$overlaps) {
                $startFormatted = date('Y-m-d H:i', $slotStart);
                $endFormatted = date('Y-m-d H:i', $slotEnd);
                $slots[] = [
                    'start' => $startFormatted,
                    'end' => $endFormatted,
                    'label' => date('d.m.Y H:i', $slotStart) . ' – ' . date('H:i', $slotEnd),
                ];
            }
        }
    }

    return $slots;
}
