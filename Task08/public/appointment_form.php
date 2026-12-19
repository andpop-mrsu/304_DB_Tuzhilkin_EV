<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';

$pdo = getDb();

$servicesStmt = $pdo->prepare(
    'SELECT s.id, s.title, s.price, s.duration_minutes, sc.name AS category_name
     FROM services s
     INNER JOIN service_categories sc ON sc.id = s.category_id
     ORDER BY sc.name, s.title'
);
$servicesStmt->execute();
$services = $servicesStmt->fetchAll();

$patientsStmt = $pdo->prepare('SELECT id, full_name, phone FROM patients ORDER BY full_name, id');
$patientsStmt->execute();
$patients = $patientsStmt->fetchAll();

$selectedServiceId = null;
$selectedService = null;
$availableDoctors = [];
$selectedDoctorId = null;
$availableSlots = [];
$selectedSlot = '';
$selectedPatientId = '';
$newPatientName = '';
$newPatientPhone = '';
$errors = [];

$rawServiceId = $_POST['service_id'] ?? $_GET['service_id'] ?? '';
if ((string) $rawServiceId !== '' && ctype_digit((string) $rawServiceId)) {
    $sid = (int) $rawServiceId;
    foreach ($services as $srv) {
        if ((int) $srv['id'] === $sid) {
            $selectedServiceId = $sid;
            $selectedService = $srv;
            break;
        }
    }
}

if ($selectedServiceId !== null) {
    $doctorsStmt = $pdo->prepare(
        "SELECT d.id, d.full_name, sp.name AS specialization_name
         FROM doctors d
         INNER JOIN specializations sp ON sp.id = d.specialization_id
         INNER JOIN specialization_services ss ON ss.specialization_id = sp.id
         WHERE ss.service_id = :service_id
           AND d.status = 'active'
         ORDER BY d.full_name, d.id"
    );
    $doctorsStmt->execute([':service_id' => $selectedServiceId]);
    $availableDoctors = $doctorsStmt->fetchAll();
}

$rawDoctorId = $_POST['doctor_id'] ?? $_GET['doctor_id'] ?? '';
if ((string) $rawDoctorId !== '' && ctype_digit((string) $rawDoctorId)) {
    $did = (int) $rawDoctorId;
    foreach ($availableDoctors as $doc) {
        if ((int) $doc['id'] === $did) {
            $selectedDoctorId = $did;
            break;
        }
    }
}

if ($selectedService !== null && $selectedDoctorId !== null) {
    $availableSlots = getAvailableSlots($pdo, $selectedDoctorId, (int) $selectedService['duration_minutes']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_appointment'])) {
    $selectedSlot = trim((string) ($_POST['slot'] ?? ''));
    $selectedPatientId = trim((string) ($_POST['patient_id'] ?? ''));
    $newPatientName = trim((string) ($_POST['new_patient_name'] ?? ''));
    $newPatientPhone = trim((string) ($_POST['new_patient_phone'] ?? ''));

    if ($selectedServiceId === null || $selectedService === null) {
        $errors[] = 'Выберите услугу.';
    }
    if ($selectedDoctorId === null) {
        $errors[] = 'Выберите врача, который оказывает выбранную услугу.';
    }

    $matchedSlot = null;
    foreach ($availableSlots as $slot) {
        $key = $slot['start'] . '|' . $slot['end'];
        if ($key === $selectedSlot) {
            $matchedSlot = $slot;
            break;
        }
    }
    if ($matchedSlot === null) {
        $errors[] = 'Выберите корректное доступное время приёма.';
    }

    $patientIdToUse = null;
    if ($selectedPatientId === 'new') {
        if ($newPatientName === '') {
            $errors[] = 'Укажите ФИО нового пациента.';
        }
        if ($newPatientPhone === '') {
            $errors[] = 'Укажите телефон нового пациента.';
        }
    } elseif ($selectedPatientId !== '' && ctype_digit($selectedPatientId)) {
        $pid = (int) $selectedPatientId;
        foreach ($patients as $patient) {
            if ((int) $patient['id'] === $pid) {
                $patientIdToUse = $pid;
                break;
            }
        }
        if ($patientIdToUse === null) {
            $errors[] = 'Выбран некорректный пациент.';
        }
    } else {
        $errors[] = 'Выберите существующего пациента или добавьте нового.';
    }

    if (count($errors) === 0 && $matchedSlot !== null) {
        try {
            $pdo->beginTransaction();

            if ($selectedPatientId === 'new') {
                $insertPatient = $pdo->prepare(
                    'INSERT INTO patients (full_name, phone) VALUES (:full_name, :phone)'
                );
                $insertPatient->execute([
                    ':full_name' => $newPatientName,
                    ':phone' => $newPatientPhone,
                ]);
                $patientIdToUse = (int) $pdo->lastInsertId();
            }

            $insertAppointment = $pdo->prepare(
                "INSERT INTO appointments (doctor_id, patient_id, service_id, start_time, end_time, status)
                 VALUES (:doctor_id, :patient_id, :service_id, :start_time, :end_time, 'scheduled')"
            );
            $insertAppointment->execute([
                ':doctor_id' => $selectedDoctorId,
                ':patient_id' => $patientIdToUse,
                ':service_id' => $selectedServiceId,
                ':start_time' => $matchedSlot['start'],
                ':end_time' => $matchedSlot['end'],
            ]);

            $pdo->commit();
            redirect('appointments.php?msg=created');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
                $errors[] = 'Пациент с таким номером телефона уже зарегистрирован.';
            } else {
                $errors[] = 'Ошибка сохранения записи: ' . $e->getMessage();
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
    <title>Предварительная запись на приём</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <h1>Предварительная запись к врачу</h1>

        <nav class="nav">
            <a href="index.php">Врачи</a>
            <a href="doctor_form.php">Добавить врача</a>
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

        <!-- Шаг 1 и 2: выбор услуги и врача (фильтрация на стороне сервера через PDO) -->
        <form class="form-grid" method="get" action="appointment_form.php">
            <div class="form-group">
                <label for="service_id">1. Выберите услугу</label>
                <select id="service_id" name="service_id" onchange="this.form.submit()">
                    <option value="">— Выберите услугу —</option>
                    <?php foreach ($services as $srv): ?>
                        <?php $sid = (int) $srv['id']; ?>
                        <option value="<?= $sid ?>"<?= $selectedServiceId === $sid ? ' selected' : '' ?>>
                            <?= h($srv['title']) ?> (<?= h($srv['category_name']) ?>, <?= (int) $srv['duration_minutes'] ?> мин, <?= number_format((float) $srv['price'], 0, '.', ' ') ?> ₽)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($selectedServiceId !== null): ?>
                <div class="form-group">
                    <label for="doctor_id">2. Выберите врача (доступны только специалисты, оказывающие услугу)</label>
                    <?php if (count($availableDoctors) === 0): ?>
                        <p class="empty">Нет активных врачей, оказывающих выбранную услугу.</p>
                    <?php else: ?>
                        <select id="doctor_id" name="doctor_id" onchange="this.form.submit()">
                            <option value="">— Выберите врача —</option>
                            <?php foreach ($availableDoctors as $doc): ?>
                                <?php $did = (int) $doc['id']; ?>
                                <option value="<?= $did ?>"<?= $selectedDoctorId === $did ? ' selected' : '' ?>>
                                    <?= h($doc['full_name']) ?> (<?= h($doc['specialization_name']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <noscript>
                <div class="form-actions">
                    <button class="btn" type="submit">Показать доступных врачей и время</button>
                </div>
            </noscript>
        </form>

        <!-- Шаг 3 и 4: выбор свободного времени и пациента -->
        <?php if ($selectedServiceId !== null && $selectedDoctorId !== null): ?>
            <hr style="margin: 22px 0; border: 0; border-top: 1px solid #e2e8f0;">

            <?php if (count($availableSlots) === 0): ?>
                <div class="alert alert-info">
                    У выбранного врача нет свободных окон в графике для этой услуги.
                    Вы можете добавить смену в <a href="schedule.php?doctor_id=<?= $selectedDoctorId ?>">графике врача</a>.
                </div>
            <?php else: ?>
                <form class="form-grid" method="post" action="appointment_form.php">
                    <input type="hidden" name="service_id" value="<?= $selectedServiceId ?>">
                    <input type="hidden" name="doctor_id" value="<?= $selectedDoctorId ?>">

                    <div class="form-group">
                        <label for="slot">3. Доступное время приёма</label>
                        <select id="slot" name="slot" required>
                            <option value="">— Выберите время —</option>
                            <?php foreach ($availableSlots as $slot): ?>
                                <?php $slotKey = $slot['start'] . '|' . $slot['end']; ?>
                                <option value="<?= h($slotKey) ?>"<?= $selectedSlot === $slotKey ? ' selected' : '' ?>>
                                    <?= h($slot['label']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="patient_id">4. Пациент</label>
                        <select id="patient_id" name="patient_id" required>
                            <option value="">— Выберите пациента —</option>
                            <?php foreach ($patients as $patient): ?>
                                <?php $pid = (string) $patient['id']; ?>
                                <option value="<?= h($pid) ?>"<?= $selectedPatientId === $pid ? ' selected' : '' ?>>
                                    <?= h($patient['full_name']) ?> (<?= h($patient['phone']) ?>)
                                </option>
                            <?php endforeach; ?>
                            <option value="new"<?= $selectedPatientId === 'new' ? ' selected' : '' ?>>+ Новый пациент</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="new_patient_name">ФИО нового пациента (если выбран «+ Новый пациент»)</label>
                        <input type="text" id="new_patient_name" name="new_patient_name" value="<?= h($newPatientName) ?>" placeholder="Иванова Ольга Сергеевна">
                    </div>

                    <div class="form-group">
                        <label for="new_patient_phone">Телефон нового пациента</label>
                        <input type="text" id="new_patient_phone" name="new_patient_phone" value="<?= h($newPatientPhone) ?>" placeholder="+79114445566">
                    </div>

                    <div class="form-actions">
                        <button class="btn btn-primary" type="submit" name="save_appointment" value="1">Записаться</button>
                        <a class="btn" href="index.php">Отмена</a>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>
