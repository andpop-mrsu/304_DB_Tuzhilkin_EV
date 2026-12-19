<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';

$pdo = getDb();

$specsStmt = $pdo->prepare('SELECT id, name FROM specializations ORDER BY name, id');
$specsStmt->execute();
$specializations = $specsStmt->fetchAll();

$rawId = $_GET['id'] ?? $_POST['id'] ?? '';
$isEdit = false;
$doctorId = null;

$form = [
    'full_name' => '',
    'specialization_id' => $specializations ? (string) $specializations[0]['id'] : '',
    'phone' => '',
    'salary_percent' => '35',
    'hire_date' => date('Y-m-d'),
    'dismissal_date' => '',
    'status' => 'active',
];

$errors = [];

if ((string) $rawId !== '') {
    if (!ctype_digit((string) $rawId)) {
        redirect('index.php');
    }
    $doctorId = (int) $rawId;
    $stmt = $pdo->prepare('SELECT * FROM doctors WHERE id = :id');
    $stmt->execute([':id' => $doctorId]);
    $existing = $stmt->fetch();
    if (!$existing) {
        redirect('index.php');
    }
    $isEdit = true;
    $form = [
        'full_name' => (string) $existing['full_name'],
        'specialization_id' => (string) $existing['specialization_id'],
        'phone' => (string) $existing['phone'],
        'salary_percent' => (string) $existing['salary_percent'],
        'hire_date' => (string) $existing['hire_date'],
        'dismissal_date' => (string) ($existing['dismissal_date'] ?? ''),
        'status' => (string) $existing['status'],
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
    $form['specialization_id'] = trim((string) ($_POST['specialization_id'] ?? ''));
    $form['phone'] = trim((string) ($_POST['phone'] ?? ''));
    $form['salary_percent'] = trim((string) ($_POST['salary_percent'] ?? ''));
    $form['hire_date'] = trim((string) ($_POST['hire_date'] ?? ''));
    $form['dismissal_date'] = trim((string) ($_POST['dismissal_date'] ?? ''));
    $form['status'] = trim((string) ($_POST['status'] ?? 'active'));

    $validSpecIds = [];
    foreach ($specializations as $spec) {
        $validSpecIds[(int) $spec['id']] = true;
    }

    if ($form['full_name'] === '') {
        $errors[] = 'Укажите ФИО врача.';
    }
    if (!ctype_digit($form['specialization_id']) || !isset($validSpecIds[(int) $form['specialization_id']])) {
        $errors[] = 'Выберите корректную специализацию.';
    }
    if ($form['phone'] === '') {
        $errors[] = 'Укажите телефон врача.';
    }
    if (!is_numeric($form['salary_percent']) || (float) $form['salary_percent'] <= 0 || (float) $form['salary_percent'] > 100) {
        $errors[] = 'Процент от оказанных услуг должен быть в диапазоне от 0.1 до 100.';
    }
    if ($form['hire_date'] === '') {
        $errors[] = 'Укажите дату приёма на работу.';
    }
    if (!in_array($form['status'], ['active', 'dismissed'], true)) {
        $errors[] = 'Указан некорректный статус.';
    }
    if ($form['status'] === 'active') {
        $form['dismissal_date'] = '';
    } elseif ($form['dismissal_date'] === '') {
        $errors[] = 'Для уволенного врача необходимо указать дату увольнения.';
    } elseif ($form['dismissal_date'] < $form['hire_date']) {
        $errors[] = 'Дата увольнения не может быть раньше даты приёма на работу.';
    }

    if (count($errors) === 0) {
        $dismissalValue = $form['status'] === 'dismissed' ? $form['dismissal_date'] : null;

        try {
            if ($isEdit && $doctorId !== null) {
                $updateStmt = $pdo->prepare(
                    'UPDATE doctors
                     SET specialization_id = :specialization_id,
                         full_name = :full_name,
                         phone = :phone,
                         salary_percent = :salary_percent,
                         hire_date = :hire_date,
                         dismissal_date = :dismissal_date,
                         status = :status
                     WHERE id = :id'
                );
                $updateStmt->execute([
                    ':specialization_id' => (int) $form['specialization_id'],
                    ':full_name' => $form['full_name'],
                    ':phone' => $form['phone'],
                    ':salary_percent' => (float) $form['salary_percent'],
                    ':hire_date' => $form['hire_date'],
                    ':dismissal_date' => $dismissalValue,
                    ':status' => $form['status'],
                    ':id' => $doctorId,
                ]);
                redirect('index.php?msg=updated');
            } else {
                $insertStmt = $pdo->prepare(
                    'INSERT INTO doctors (specialization_id, full_name, phone, salary_percent, hire_date, dismissal_date, status)
                     VALUES (:specialization_id, :full_name, :phone, :salary_percent, :hire_date, :dismissal_date, :status)'
                );
                $insertStmt->execute([
                    ':specialization_id' => (int) $form['specialization_id'],
                    ':full_name' => $form['full_name'],
                    ':phone' => $form['phone'],
                    ':salary_percent' => (float) $form['salary_percent'],
                    ':hire_date' => $form['hire_date'],
                    ':dismissal_date' => $dismissalValue,
                    ':status' => $form['status'],
                ]);
                redirect('index.php?msg=created');
            }
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
                $errors[] = 'Врач с таким номером телефона уже существует.';
            } else {
                $errors[] = 'Ошибка сохранения: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isEdit ? 'Редактирование врача' : 'Добавление врача' ?></title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <h1><?= $isEdit ? 'Редактирование данных врача' : 'Добавление нового врача' ?></h1>

        <nav class="nav">
            <a href="index.php">Врачи</a>
            <a href="appointment_form.php">Предварительная запись</a>
            <a href="appointments.php">Список записей</a>
        </nav>

        <?php if (count($errors) > 0): ?>
            <div class="alert alert-error">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= h($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form class="form-grid" method="post" action="doctor_form.php<?= $isEdit ? '?id=' . (int) $doctorId : '' ?>">
            <?php if ($isEdit && $doctorId !== null): ?>
                <input type="hidden" name="id" value="<?= $doctorId ?>">
            <?php endif; ?>

            <div class="form-group">
                <label for="full_name">ФИО врача</label>
                <input type="text" id="full_name" name="full_name" value="<?= h($form['full_name']) ?>" required>
            </div>

            <div class="form-group">
                <label for="specialization_id">Специализация</label>
                <select id="specialization_id" name="specialization_id" required>
                    <?php foreach ($specializations as $spec): ?>
                        <?php $specId = (int) $spec['id']; ?>
                        <option value="<?= $specId ?>"<?= (int) $form['specialization_id'] === $specId ? ' selected' : '' ?>>
                            <?= h($spec['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="phone">Телефон</label>
                <input type="text" id="phone" name="phone" value="<?= h($form['phone']) ?>" placeholder="+79001234567" required>
            </div>

            <div class="form-group">
                <label for="salary_percent">Процент от оказанных услуг (%)</label>
                <input type="number" id="salary_percent" name="salary_percent" step="0.1" min="0.1" max="100" value="<?= h($form['salary_percent']) ?>" required>
            </div>

            <div class="form-group">
                <label for="hire_date">Дата приёма на работу</label>
                <input type="date" id="hire_date" name="hire_date" value="<?= h($form['hire_date']) ?>" required>
            </div>

            <div class="form-group">
                <label for="status">Статус</label>
                <select id="status" name="status">
                    <option value="active"<?= $form['status'] === 'active' ? ' selected' : '' ?>>Работает</option>
                    <option value="dismissed"<?= $form['status'] === 'dismissed' ? ' selected' : '' ?>>Уволен</option>
                </select>
            </div>

            <div class="form-group">
                <label for="dismissal_date">Дата увольнения (если уволен)</label>
                <input type="date" id="dismissal_date" name="dismissal_date" value="<?= h($form['dismissal_date']) ?>">
            </div>

            <div class="form-actions">
                <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Сохранить изменения' : 'Добавить врача' ?></button>
                <a class="btn" href="index.php">Отмена</a>
            </div>
        </form>
    </div>
</body>
</html>
