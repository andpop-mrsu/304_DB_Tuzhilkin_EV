<?php

declare(strict_types=1);

$dbPath = __DIR__ . '/clinic.db';
$errorMessage = null;
$doctors = [];
$procedures = [];
$selectedDoctorId = null;

if (!file_exists($dbPath)) {
    $errorMessage = 'Файл базы данных не найден.';
} else {
    try {
        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');

        $doctorsStmt = $pdo->prepare('SELECT id, full_name FROM doctors ORDER BY full_name, id');
        $doctorsStmt->execute();
        $doctors = $doctorsStmt->fetchAll();

        $validDoctorIds = [];
        foreach ($doctors as $doctor) {
            $validDoctorIds[(int) $doctor['id']] = true;
        }

        $rawDoctorId = isset($_GET['doctor_id']) ? trim((string) $_GET['doctor_id']) : '';
        if ($rawDoctorId !== '') {
            if (!ctype_digit($rawDoctorId) || !isset($validDoctorIds[(int) $rawDoctorId])) {
                $errorMessage = 'Указан некорректный номер врача.';
            } else {
                $selectedDoctorId = (int) $rawDoctorId;
            }
        }

        if ($errorMessage === null) {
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
        }
    } catch (PDOException $e) {
        $errorMessage = 'Ошибка работы с базой данных: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Оказанные услуги врачей клиники</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            margin: 0;
            padding: 24px;
            background: #f5f7fa;
            color: #1f2937;
        }
        .container {
            max-width: 960px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
            padding: 24px;
        }
        h1 {
            margin: 0 0 18px;
            font-size: 24px;
        }
        .filter-form {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
        }
        select, button, a.btn {
            font-size: 14px;
            padding: 8px 12px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
        }
        button {
            background: #2563eb;
            color: #ffffff;
            border-color: #2563eb;
            cursor: pointer;
        }
        button:hover {
            background: #1d4ed8;
        }
        a.btn {
            text-decoration: none;
            color: #334155;
            background: #f1f5f9;
        }
        .error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
            padding: 12px 14px;
            border-radius: 6px;
            margin-bottom: 16px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 10px 12px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
        }
        th {
            background: #f8fafc;
            font-weight: 600;
        }
        .num {
            text-align: right;
            white-space: nowrap;
        }
        .empty {
            color: #64748b;
            font-style: italic;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Оказанные услуги врачей клиники</h1>

        <form class="filter-form" method="get" action="index.php">
            <label for="doctor_id">Врач:</label>
            <select id="doctor_id" name="doctor_id">
                <option value="">Все врачи</option>
                <?php foreach ($doctors as $doctor): ?>
                    <?php $docId = (int) $doctor['id']; ?>
                    <option value="<?= $docId ?>"<?= $selectedDoctorId === $docId ? ' selected' : '' ?>>
                        <?= $docId ?> — <?= htmlspecialchars((string) $doctor['full_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Показать</button>
            <?php if ($selectedDoctorId !== null || $errorMessage !== null): ?>
                <a class="btn" href="index.php">Сбросить</a>
            <?php endif; ?>
        </form>

        <?php if ($errorMessage !== null): ?>
            <div class="error">
                <?= htmlspecialchars($errorMessage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
            </div>
        <?php elseif (count($procedures) === 0): ?>
            <p class="empty">Записи об оказанных услугах не найдены.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th class="num">№ врача</th>
                        <th>ФИО</th>
                        <th>Дата работы</th>
                        <th>Услуга</th>
                        <th class="num">Стоимость</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($procedures as $row): ?>
                        <tr>
                            <td class="num"><?= (int) $row['doctor_id'] ?></td>
                            <td><?= htmlspecialchars((string) $row['full_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) $row['performed_at'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) $row['service_title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                            <td class="num"><?= number_format((float) $row['actual_price'], 2, '.', ' ') ?> ₽</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</body>
</html>
