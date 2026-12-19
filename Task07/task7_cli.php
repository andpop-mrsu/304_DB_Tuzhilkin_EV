<?php

declare(strict_types=1);

if (PHP_OS_FAMILY === 'Windows') {
    @exec('chcp 65001 > nul');
}

$dbPath = __DIR__ . '/clinic.db';

if (!file_exists($dbPath)) {
    fwrite(STDERR, "Ошибка: файл базы данных не найден: {$dbPath}\n");
    exit(1);
}

try {
    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
} catch (PDOException $e) {
    fwrite(STDERR, "Ошибка подключения к БД: {$e->getMessage()}\n");
    exit(1);
}

function displayLength(string $text): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($text, 'UTF-8');
    }

    $count = preg_match_all('/./us', $text);
    return $count === false ? strlen($text) : $count;
}

function padCell(string $text, int $width, bool $alignRight = false): string
{
    $padding = max(0, $width - displayLength($text));
    $spaces = str_repeat(' ', $padding);

    return $alignRight ? ($spaces . $text) : ($text . $spaces);
}

/**
 * @param array<int, string> $headers
 * @param array<int, array<int, string>> $rows
 * @param array<int, bool> $rightAlign
 */
function renderPseudoTable(array $headers, array $rows, array $rightAlign = []): void
{
    $widths = [];
    foreach ($headers as $index => $header) {
        $widths[$index] = displayLength($header);
    }

    foreach ($rows as $row) {
        foreach ($row as $index => $cell) {
            $cellLen = displayLength($cell);
            if (!isset($widths[$index]) || $cellLen > $widths[$index]) {
                $widths[$index] = $cellLen;
            }
        }
    }

    $buildBorder = static function (string $left, string $mid, string $right) use ($widths): string {
        $segments = [];
        foreach ($widths as $width) {
            $segments[] = str_repeat('─', $width + 2);
        }
        return $left . implode($mid, $segments) . $right . PHP_EOL;
    };

    echo $buildBorder('┌', '┬', '┐');

    $headerCells = [];
    foreach ($headers as $index => $header) {
        $headerCells[] = ' ' . padCell($header, $widths[$index]) . ' ';
    }
    echo '│' . implode('│', $headerCells) . '│' . PHP_EOL;
    echo $buildBorder('├', '┼', '┤');

    foreach ($rows as $row) {
        $cells = [];
        foreach ($row as $index => $cell) {
            $isRight = $rightAlign[$index] ?? false;
            $cells[] = ' ' . padCell($cell, $widths[$index], $isRight) . ' ';
        }
        echo '│' . implode('│', $cells) . '│' . PHP_EOL;
    }

    echo $buildBorder('└', '┴', '┘');
}

$doctorsStmt = $pdo->prepare('SELECT id, full_name FROM doctors ORDER BY full_name, id');
$doctorsStmt->execute();
$doctors = $doctorsStmt->fetchAll();

if (count($doctors) === 0) {
    echo "В базе данных нет врачей.\n";
    exit(0);
}

$validDoctorIds = [];
echo "Список врачей:\n";
foreach ($doctors as $doctor) {
    $doctorId = (int) $doctor['id'];
    $validDoctorIds[$doctorId] = $doctor['full_name'];
    echo sprintf("  %d — %s\n", $doctorId, $doctor['full_name']);
}
echo "\n";

$selectedDoctorId = null;

while (true) {
    echo "Введите номер врача (или нажмите Enter для вывода всех): ";
    $rawInput = fgets(STDIN);

    if ($rawInput === false) {
        echo "\n";
        break;
    }

    $input = trim($rawInput);

    if ($input === '') {
        $selectedDoctorId = null;
        break;
    }

    if (!ctype_digit($input)) {
        echo "Ошибка: введите корректный положительный номер врача или нажмите Enter.\n";
        continue;
    }

    $parsedId = (int) $input;
    if (!isset($validDoctorIds[$parsedId])) {
        echo "Ошибка: врач с номером {$parsedId} не найден в базе данных.\n";
        continue;
    }

    $selectedDoctorId = $parsedId;
    break;
}

if ($selectedDoctorId === null) {
    $proceduresStmt = $pdo->prepare(
        'SELECT d.id AS doctor_id, d.full_name, cp.performed_at, s.title AS service_title, cp.actual_price
         FROM completed_procedures cp
         INNER JOIN doctors d ON d.id = cp.doctor_id
         INNER JOIN services s ON s.id = cp.service_id
         ORDER BY d.full_name, cp.performed_at, cp.id'
    );
    $proceduresStmt->execute();
} else {
    $proceduresStmt = $pdo->prepare(
        'SELECT d.id AS doctor_id, d.full_name, cp.performed_at, s.title AS service_title, cp.actual_price
         FROM completed_procedures cp
         INNER JOIN doctors d ON d.id = cp.doctor_id
         INNER JOIN services s ON s.id = cp.service_id
         WHERE d.id = :doctor_id
         ORDER BY d.full_name, cp.performed_at, cp.id'
    );
    $proceduresStmt->execute([':doctor_id' => $selectedDoctorId]);
}

$procedures = $proceduresStmt->fetchAll();

echo "\n";
if ($selectedDoctorId === null) {
    echo "Оказанные услуги (все врачи):\n";
} else {
    echo "Оказанные услуги (врач #{$selectedDoctorId} — {$validDoctorIds[$selectedDoctorId]}):\n";
}

if (count($procedures) === 0) {
    echo "Записи об оказанных услугах не найдены.\n";
    exit(0);
}

$tableHeaders = ['№ врача', 'ФИО', 'Дата работы', 'Услуга', 'Стоимость'];
$tableRows = [];
foreach ($procedures as $row) {
    $tableRows[] = [
        (string) $row['doctor_id'],
        (string) $row['full_name'],
        (string) $row['performed_at'],
        (string) $row['service_title'],
        number_format((float) $row['actual_price'], 2, '.', ' ') . ' ₽',
    ];
}

renderPseudoTable($tableHeaders, $tableRows, [true, false, false, false, true]);
