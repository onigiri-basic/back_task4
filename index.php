<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Настройки подключения к БД
$host = 'localhost';
$dbname = 'u82671';
$username = 'u82671';
$password = '1266050';

// Инициализация переменных
$errors = [];
$success = false;
$formData = [];
$cookie_name = 'form_data';
$error_cookie_name = 'form_errors';

// Функция для безопасного получения POST данных
function getPostValue($key, $default = '') {
    return isset($_POST[$key]) ? trim($_POST[$key]) : $default;
}

// Функция для сохранения данных в Cookies на 1 год
function saveToCookies($data) {
    $cookie_value = json_encode($data);
    setcookie('form_data', $cookie_value, time() + (365 * 24 * 60 * 60), '/');
}

// Функция для сохранения ошибок в Cookies до конца сессии
function saveErrorsToCookies($errors) {
    $cookie_value = json_encode($errors);
    setcookie('form_errors', $cookie_value, 0, '/');
}

// Функция для получения данных из Cookies
function getFromCookies($name) {
    return isset($_COOKIE[$name]) ? json_decode($_COOKIE[$name], true) : null;
}

// Функция для удаления Cookies с ошибками
function clearErrorCookies() {
    setcookie('form_errors', '', time() - 3600, '/');
}

// Подключение к базе данных
try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
} catch (PDOException $e) {
    die("Ошибка подключения к базе данных: " . $e->getMessage());
}

// Функции валидации с регулярными выражениями
function validateFullname($fullname) {
    if (empty($fullname)) {
        return [
            'valid' => false,
            'message' => 'ФИО обязательно для заполнения.',
            'allowed_chars' => 'Допустимые символы: буквы русского и английского алфавита, пробелы и дефисы.'
        ];
    }
    if (strlen($fullname) > 150) {
        return [
            'valid' => false,
            'message' => 'ФИО не должно превышать 150 символов.',
            'allowed_chars' => 'Максимальная длина: 150 символов.'
        ];
    }
    if (!preg_match('/^[a-zA-Zа-яА-ЯёЁ\s\-]+$/u', $fullname)) {
        return [
            'valid' => false,
            'message' => 'ФИО содержит недопустимые символы.',
            'allowed_chars' => 'Допустимые символы: буквы русского и английского алфавита, пробелы и дефисы.'
        ];
    }
    return ['valid' => true];
}

function validatePhone($phone) {
    if (!empty($phone)) {
        if (strlen($phone) > 50) {
            return [
                'valid' => false,
                'message' => 'Телефон не должен превышать 50 символов.',
                'allowed_chars' => 'Максимальная длина: 50 символов.'
            ];
        }
        if (!preg_match('/^[\+\d\s\-\(\)]+$/', $phone)) {
            return [
                'valid' => false,
                'message' => 'Некорректный формат телефона.',
                'allowed_chars' => 'Допустимые символы: цифры, знак +, пробелы, дефисы и скобки.'
            ];
        }
        // Проверка на наличие хотя бы одной цифры
        if (!preg_match('/\d/', $phone)) {
            return [
                'valid' => false,
                'message' => 'Телефон должен содержать хотя бы одну цифру.',
                'allowed_chars' => 'Допустимые символы: цифры, знак +, пробелы, дефисы и скобки.'
            ];
        }
    }
    return ['valid' => true];
}

function validateEmail($email) {
    if (empty($email)) {
        return [
            'valid' => false,
            'message' => 'E-mail обязателен для заполнения.',
            'allowed_chars' => 'Допустимый формат: example@domain.com'
        ];
    }
    if (strlen($email) > 100) {
        return [
            'valid' => false,
            'message' => 'E-mail не должен превышать 100 символов.',
            'allowed_chars' => 'Максимальная длина: 100 символов.'
        ];
    }
    if (!preg_match('/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', $email)) {
        return [
            'valid' => false,
            'message' => 'Некорректный формат e-mail.',
            'allowed_chars' => 'Допустимые символы: латинские буквы, цифры, точка, дефис, подчеркивание, знак @'
        ];
    }
    return ['valid' => true];
}

function validateBirthdate($birthdate) {
    if (!empty($birthdate)) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthdate)) {
            return [
                'valid' => false,
                'message' => 'Некорректный формат даты.',
                'allowed_chars' => 'Допустимый формат: ГГГГ-ММ-ДД'
            ];
        }
        $date = DateTime::createFromFormat('Y-m-d', $birthdate);
        if (!$date || $date->format('Y-m-d') !== $birthdate) {
            return [
                'valid' => false,
                'message' => 'Некорректная дата рождения.',
                'allowed_chars' => 'Допустимый формат: ГГГГ-ММ-ДД'
            ];
        }
        if ($date > new DateTime()) {
            return [
                'valid' => false,
                'message' => 'Дата рождения не может быть в будущем.',
                'allowed_chars' => 'Допустимый формат: ГГГГ-ММ-ДД'
            ];
        }
    }
    return ['valid' => true];
}

function validateGender($gender) {
    $allowed = ['male', 'female', 'other', 'unspecified'];
    if (!in_array($gender, $allowed)) {
        return [
            'valid' => false,
            'message' => 'Некорректное значение пола.',
            'allowed_chars' => 'Допустимые значения: male, female, other, unspecified'
        ];
    }
    return ['valid' => true];
}

function validateLanguages($languages, $pdo) {
    if (empty($languages)) {
        return [
            'valid' => false,
            'message' => 'Выберите хотя бы один язык программирования.',
            'allowed_chars' => 'Необходимо выбрать хотя бы один язык из списка'
        ];
    }
    if (count($languages) > 12) {
        return [
            'valid' => false,
            'message' => 'Выбрано слишком много языков.',
            'allowed_chars' => 'Максимальное количество языков: 12'
        ];
    }
    
    // Проверка на допустимые символы в названиях языков
    foreach ($languages as $lang) {
        if (!preg_match('/^[a-zA-Z\+\#]+$/', $lang)) {
            return [
                'valid' => false,
                'message' => 'Название языка содержит недопустимые символы.',
                'allowed_chars' => 'Допустимые символы: латинские буквы, знаки + и #'
            ];
        }
    }
    
    // Проверяем, что все выбранные языки существуют в БД
    $placeholders = str_repeat('?,', count($languages) - 1) . '?';
    $stmt = $pdo->prepare("SELECT id FROM programming_languages WHERE name IN ($placeholders)");
    $stmt->execute($languages);
    $existing = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (count($existing) != count($languages)) {
        return [
            'valid' => false,
            'message' => 'Один или несколько выбранных языков не поддерживаются.',
            'allowed_chars' => 'Выберите языки из предложенного списка'
        ];
    }
    return ['valid' => true];
}

function validateBiography($bio) {
    if (!empty($bio)) {
        if (strlen($bio) > 10000) {
            return [
                'valid' => false,
                'message' => 'Биография не должна превышать 10000 символов.',
                'allowed_chars' => 'Максимальная длина: 10000 символов.'
            ];
        }
        // Проверка на недопустимые символы (разрешаем буквы, цифры, пробелы и основные знаки препинания)
        if (!preg_match('/^[a-zA-Zа-яА-ЯёЁ0-9\s\.\,\!\?\-\:\;\"\'\(\)\[\]\{\}\@\#\$\%\^\&\*\+\=\/\\\|<>~`\_]*$/u', $bio)) {
            return [
                'valid' => false,
                'message' => 'Биография содержит недопустимые символы.',
                'allowed_chars' => 'Допустимые символы: буквы, цифры, пробелы, знаки препинания и специальные символы'
            ];
        }
    }
    return ['valid' => true];
}

function validateContract($contract) {
    if (!isset($contract) || ($contract != 'on' && $contract != '1' && $contract !== true)) {
        return [
            'valid' => false,
            'message' => 'Необходимо подтвердить ознакомление с контрактом.',
            'allowed_chars' => 'Поставьте галочку для подтверждения'
        ];
    }
    return ['valid' => true];
}

// Обработка отправки формы
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Сбор данных
    $formData = [
        'fullname' => getPostValue('fullname'),
        'phone' => getPostValue('phone'),
        'email' => getPostValue('email'),
        'birthdate' => getPostValue('birthdate'),
        'gender' => getPostValue('gender', 'unspecified'),
        'languages' => isset($_POST['fav_langs']) ? $_POST['fav_langs'] : [],
        'biography' => getPostValue('bio'),
        'contract' => isset($_POST['contract_agreed']) ? $_POST['contract_agreed'] : ''
    ];
    
    // Валидация всех полей
    $validationResults = [];
    $validationResults['fullname'] = validateFullname($formData['fullname']);
    $validationResults['phone'] = validatePhone($formData['phone']);
    $validationResults['email'] = validateEmail($formData['email']);
    $validationResults['birthdate'] = validateBirthdate($formData['birthdate']);
    $validationResults['gender'] = validateGender($formData['gender']);
    $validationResults['languages'] = validateLanguages($formData['languages'], $pdo);
    $validationResults['biography'] = validateBiography($formData['biography']);
    $validationResults['contract'] = validateContract($formData['contract']);
    
    // Собираем ошибки
    foreach ($validationResults as $field => $result) {
        if (!$result['valid']) {
            $errors[$field] = [
                'message' => $result['message'],
                'allowed_chars' => $result['allowed_chars']
            ];
        }
    }
    
    // Если ошибок нет - сохраняем в БД и Cookies
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Вставка в таблицу applications
            $stmt = $pdo->prepare("
                INSERT INTO applications (fullname, phone, email, birthdate, gender, biography, contract_agreed)
                VALUES (:fullname, :phone, :email, :birthdate, :gender, :biography, :contract)
            ");
            
            $stmt->execute([
                ':fullname' => $formData['fullname'],
                ':phone' => $formData['phone'] ?: null,
                ':email' => $formData['email'],
                ':birthdate' => $formData['birthdate'] ?: null,
                ':gender' => $formData['gender'],
                ':biography' => $formData['biography'] ?: null,
                ':contract' => $formData['contract'] == 'on' ? 1 : 0
            ]);
            
            $applicationId = $pdo->lastInsertId();
            
            // Вставка языков программирования
            $stmtLang = $pdo->prepare("SELECT id FROM programming_languages WHERE name = ?");
            $stmtInsert = $pdo->prepare("
                INSERT INTO application_languages (application_id, language_id)
                VALUES (?, ?)
            ");
            
            foreach ($formData['languages'] as $langName) {
                $stmtLang->execute([$langName]);
                $langId = $stmtLang->fetchColumn();
                if ($langId) {
                    $stmtInsert->execute([$applicationId, $langId]);
                }
            }
            
            $pdo->commit();
            
            // Сохраняем успешные данные в Cookies на 1 год
            saveToCookies($formData);
            clearErrorCookies();
            
            $success = true;
            $formData = [];
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $errors['db'] = [
                'message' => 'Ошибка сохранения данных: ' . $e->getMessage(),
                'allowed_chars' => ''
            ];
        }
    } else {
        // Сохраняем ошибки в Cookies до конца сессии
        saveErrorsToCookies($errors);
    }
} else {
    // GET запрос - проверяем наличие ошибок в Cookies
    if ($error_data = getFromCookies($error_cookie_name)) {
        $errors = $error_data;
        clearErrorCookies();
    }
    
    // Проверяем наличие сохраненных данных в Cookies
    if ($saved_data = getFromCookies($cookie_name)) {
        $formData = $saved_data;
    }
}

// Функция для получения CSS класса ошибки
function getErrorClass($field) {
    global $errors;
    return isset($errors[$field]) ? 'field-error' : '';
}

// Функция для получения сообщения об ошибке
function getErrorMessage($field) {
    global $errors;
    if (isset($errors[$field])) {
        return $errors[$field]['message'] . ' ' . $errors[$field]['allowed_chars'];
    }
    return '';
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Анкета разработчика</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            background: linear-gradient(145deg, #e0eaf4 0%, #cfdef3 100%);
            font-family: 'Segoe UI', 'Roboto', system-ui, sans-serif;
            padding: 2rem 1.5rem;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        
        .form-container {
            max-width: 980px;
            width: 100%;
            background: rgba(255, 255, 255, 0.97);
            border-radius: 2rem;
            box-shadow: 0 25px 45px -12px rgba(0, 0, 0, 0.35);
            overflow: hidden;
        }
        
        .form-header {
            background: linear-gradient(135deg, #1a2a3f, #0f1a2a);
            padding: 1.8rem 2.5rem;
            color: white;
        }
        
        .form-header h1 {
            font-weight: 600;
            font-size: 1.9rem;
            margin-bottom: 0.3rem;
        }
        
        .form-header p {
            font-size: 0.95rem;
            opacity: 0.85;
        }
        
        .form-body {
            padding: 2rem 2.5rem;
        }
        
        .field-group {
            margin-bottom: 1.7rem;
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            gap: 0.75rem;
        }
        
        .field-group label {
            width: 180px;
            font-weight: 600;
            color: #1f2e45;
            font-size: 0.95rem;
            padding-top: 0.6rem;
            flex-shrink: 0;
        }
        
        .field-group .input-wrapper {
            flex: 1;
            min-width: 220px;
        }
        
        input, select, textarea {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1.5px solid #e2e8f0;
            border-radius: 1rem;
            font-size: 0.95rem;
            font-family: inherit;
            transition: all 0.2s ease;
            outline: none;
        }
        
        input:focus, select:focus, textarea:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59,130,246,0.2);
        }
        
        .field-error input,
        .field-error select,
        .field-error textarea {
            border-color: #dc2626;
            background-color: #fff5f5;
        }
        
        .field-error input:focus,
        .field-error select:focus,
        .field-error textarea:focus {
            box-shadow: 0 0 0 3px rgba(220,38,38,0.2);
        }
        
        .error-message {
            color: #dc2626;
            font-size: 0.85rem;
            margin-top: 0.3rem;
            padding: 0.5rem;
            background: #fff5f5;
            border-left: 3px solid #dc2626;
            border-radius: 0.3rem;
        }
        
        .radio-group {
            display: flex;
            gap: 1.8rem;
            align-items: center;
            flex-wrap: wrap;
            background: #f8fafc;
            padding: 0.6rem 1rem;
            border-radius: 1rem;
            border: 1.5px solid #e2edf7;
        }
        
        .radio-group label {
            width: auto;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            cursor: pointer;
            padding-top: 0;
        }
        
        .radio-group input {
            width: 18px;
            height: 18px;
            accent-color: #3b82f6;
        }
        
        .checkbox-wrapper {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            background: #f8fafd;
            padding: 0.6rem 1rem;
            border-radius: 1rem;
            border: 1px solid #e2edf7;
        }
        
        .checkbox-wrapper input {
            width: 20px;
            height: 20px;
            accent-color: #2563eb;
        }
        
        .checkbox-wrapper label {
            font-weight: 500;
            cursor: pointer;
        }
        
        select[multiple] {
            min-height: 140px;
            background: white;
        }
        
        select[multiple] option {
            padding: 0.6rem 0.8rem;
            border-bottom: 1px solid #ecf3f9;
        }
        
        select[multiple] option:checked {
            background: #3b82f6 linear-gradient(0deg, #3b82f6 0%, #3b82f6 100%);
            color: white;
        }
        
        textarea {
            resize: vertical;
            min-height: 110px;
            line-height: 1.5;
        }
        
        .action-buttons {
            margin-top: 2rem;
            text-align: right;
            border-top: 1px solid #e9eef3;
            padding-top: 1.8rem;
        }
        
        .save-btn {
            background: linear-gradient(95deg, #1e3a5f, #0f2b44);
            border: none;
            padding: 0.9rem 2.2rem;
            font-size: 1rem;
            font-weight: 600;
            border-radius: 2rem;
            color: white;
            cursor: pointer;
            transition: 0.2s;
        }
        
        .save-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 20px -12px rgba(0, 0, 0, 0.3);
        }
        
        .alert {
            padding: 1rem 1.2rem;
            border-radius: 1rem;
            margin-bottom: 1.5rem;
            font-weight: 500;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .global-errors {
            background: #fff5f5;
            border-left: 4px solid #dc2626;
            padding: 1rem;
            margin-bottom: 1.5rem;
            border-radius: 0.5rem;
        }
        
        .global-errors ul {
            margin-left: 1.5rem;
            color: #dc2626;
        }
        
        @media (max-width: 720px) {
            .form-body {
                padding: 1.5rem;
            }
            .field-group {
                flex-direction: column;
            }
            .field-group label {
                width: 100%;
            }
        }
    </style>
</head>
<body>
<div class="form-container">
    <div class="form-header">
        <h1>📄 Регистрационная анкета</h1>
        <p>Заполните данные о себе — все поля проверяются на сервере с использованием регулярных выражений</p>
    </div>
    
    <div class="form-body">
        <?php if ($success): ?>
            <div class="alert alert-success">
                ✅ Данные успешно сохранены в базу данных и Cookies!
            </div>
            <p>Ваша анкета была успешно обработана. Данные сохранены в Cookies на 1 год.</p>
        <?php endif; ?>
        
        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                ❌ При обработке формы обнаружены ошибки. Информация об ошибках сохранена в Cookies.
            </div>
            
            <div class="global-errors">
                <strong>Пожалуйста, исправьте следующие ошибки:</strong>
                <ul>
                    <?php foreach ($errors as $field => $error): ?>
                        <?php if ($field != 'db'): ?>
                            <li><strong><?php echo ucfirst($field); ?>:</strong> <?php echo htmlspecialchars($error['message']); ?></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
            
            <?php if (isset($errors['db'])): ?>
                <div class="alert alert-error">
                    💾 Ошибка базы данных: <?php echo htmlspecialchars($errors['db']['message']); ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        
        <form method="POST" action="index.php">
            <!-- ФИО -->
            <div class="field-group <?php echo getErrorClass('fullname'); ?>">
                <label for="fullname">👤 ФИО *</label>
                <div class="input-wrapper">
                    <input type="text" id="fullname" name="fullname" 
                           value="<?php echo htmlspecialchars($formData['fullname'] ?? ''); ?>" required>
                    <?php if (isset($errors['fullname'])): ?>
                        <div class="error-message">
                            <?php echo htmlspecialchars(getErrorMessage('fullname')); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Телефон -->
            <div class="field-group <?php echo getErrorClass('phone'); ?>">
                <label for="phone">📞 Телефон</label>
                <div class="input-wrapper">
                    <input type="tel" id="phone" name="phone" 
                           value="<?php echo htmlspecialchars($formData['phone'] ?? ''); ?>">
                    <?php if (isset($errors['phone'])): ?>
                        <div class="error-message">
                            <?php echo htmlspecialchars(getErrorMessage('phone')); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Email -->
            <div class="field-group <?php echo getErrorClass('email'); ?>">
                <label for="email">✉️ E-mail *</label>
                <div class="input-wrapper">
                    <input type="email" id="email" name="email" 
                           value="<?php echo htmlspecialchars($formData['email'] ?? ''); ?>" required>
                    <?php if (isset($errors['email'])): ?>
                        <div class="error-message">
                            <?php echo htmlspecialchars(getErrorMessage('email')); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Дата рождения -->
            <div class="field-group <?php echo getErrorClass('birthdate'); ?>">
                <label for="birthdate">🎂 Дата рождения</label>
                <div class="input-wrapper">
                    <input type="date" id="birthdate" name="birthdate" 
                           value="<?php echo htmlspecialchars($formData['birthdate'] ?? ''); ?>">
                    <?php if (isset($errors['birthdate'])): ?>
                        <div class="error-message">
                            <?php echo htmlspecialchars(getErrorMessage('birthdate')); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Пол -->
            <div class="field-group <?php echo getErrorClass('gender'); ?>">
                <label>⚥ Пол</label>
                <div class="input-wrapper radio-group">
                    <label><input type="radio" name="gender" value="male" 
                        <?php echo (($formData['gender'] ?? '') == 'male') ? 'checked' : ''; ?>> Мужской</label>
                    <label><input type="radio" name="gender" value="female" 
                        <?php echo (($formData['gender'] ?? '') == 'female') ? 'checked' : ''; ?>> Женский</label>
                    <label><input type="radio" name="gender" value="other" 
                        <?php echo (($formData['gender'] ?? '') == 'other') ? 'checked' : ''; ?>> Другой</label>
                    <label><input type="radio" name="gender" value="unspecified" 
                        <?php echo (($formData['gender'] ?? 'unspecified') == 'unspecified') ? 'checked' : ''; ?>> Не указан</label>
                </div>
                <?php if (isset($errors['gender'])): ?>
                    <div class="error-message">
                        <?php echo htmlspecialchars(getErrorMessage('gender')); ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Языки программирования -->
            <div class="field-group <?php echo getErrorClass('languages'); ?>">
                <label>💻 Любимые языки *</label>
                <div class="input-wrapper">
                    <select name="fav_langs[]" id="fav_langs" multiple size="6" required>
                        <?php
                        $languages = ['Pascal', 'C', 'C++', 'JavaScript', 'PHP', 'Python', 'Java', 'Haskell', 'Clojure', 'Prolog', 'Scala', 'Go'];
                        $selected_langs = $formData['languages'] ?? [];
                        foreach ($languages as $lang): ?>
                            <option value="<?php echo $lang; ?>" 
                                <?php echo in_array($lang, $selected_langs) ? 'selected' : ''; ?>>
                                <?php echo $lang; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div style="font-size:0.7rem; color:#5b6e8c; margin-top:0.3rem;">
                        Удерживайте Ctrl (Cmd) для выбора нескольких языков
                    </div>
                    <?php if (isset($errors['languages'])): ?>
                        <div class="error-message">
                            <?php echo htmlspecialchars(getErrorMessage('languages')); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Биография -->
            <div class="field-group <?php echo getErrorClass('biography'); ?>">
                <label for="bio">📝 Биография</label>
                <div class="input-wrapper">
                    <textarea id="bio" name="bio" rows="4"><?php echo htmlspecialchars($formData['biography'] ?? ''); ?></textarea>
                    <?php if (isset($errors['biography'])): ?>
                        <div class="error-message">
                            <?php echo htmlspecialchars(getErrorMessage('biography')); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Контракт -->
            <div class="field-group <?php echo getErrorClass('contract'); ?>">
                <label>📑 Согласие</label>
                <div class="input-wrapper checkbox-wrapper">
                    <input type="checkbox" id="contractCheck" name="contract_agreed" 
                        <?php echo isset($formData['contract']) && $formData['contract'] == 'on' ? 'checked' : ''; ?>>
                    <label for="contractCheck">Я ознакомлен(а) с условиями пользовательского соглашения *</label>
                </div>
                <?php if (isset($errors['contract'])): ?>
                    <div class="error-message">
                        <?php echo htmlspecialchars(getErrorMessage('contract')); ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Кнопка сохранения -->
            <div class="action-buttons">
                <button type="submit" class="save-btn">💾 Сохранить</button>
            </div>
        </form>
    </div>
</div>
</body>
</html>