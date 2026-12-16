<?php

function connectDatabase()
{
    if (!extension_loaded('pdo_sqlite')) {
        throw new RuntimeException('PHP requires pdo_sqlite');
    }

    $db = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
    $sql = file_get_contents(__DIR__ . '/countries.sql');
    if ($sql === false) {
        throw new RuntimeException('Не знайдено countries.sql');
    }
    $db->exec($sql);
    return $db;
}

function slug($text)
{
    $ascii = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : $text;
    $text = strtolower($ascii === false ? $text : $ascii);
    $id = trim(preg_replace('/[^a-z0-9]+/', '-', $text), '-');
    return substr($id, 0, 75);
}

function fetchCountries($key)
{
    if (!extension_loaded('curl')) {
        throw new RuntimeException('Увімкни curl у PHP');
    }

    $fields = 'names.common,codes.alpha_2,capitals,population,region,subregion,area.kilometers,flag.url_png';
    $all = [];
    $offset = 0;

    do {
        $url = 'https://api.restcountries.com/countries/v5?' . http_build_query([
            'response_fields' => $fields,
            'limit' => 100,
            'offset' => $offset
        ]);

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 60
        ]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $networkError = curl_error($curl);
        curl_close($curl);

        if ($body === false || $status < 200 || $status >= 300) {
            throw new RuntimeException('Помилка REST Countries: ' . ($networkError ?: 'HTTP ' . $status));
        }

        $response = json_decode($body, true);
        $objects = $response['data']['objects'] ?? null;
        $meta = $response['data']['meta'] ?? null;

        if (!is_array($objects) || !is_array($meta) || !isset($meta['more'])) {
            throw new RuntimeException('Невідомий формат відповіді REST Countries');
        }

        if ($meta['more'] && count($objects) === 0) {
            throw new RuntimeException('API повернув порожню сторінку');
        }

        $all = array_merge($all, $objects);
        $offset += count($objects);
    } while ($meta['more']);

    if (!$all) {
        throw new RuntimeException('API не повернув країни');
    }

    return $all;
}

function importCountries($db, $countries)
{
    $db->beginTransaction();

    try {
        $byCode = $db->prepare('SELECT id FROM countries WHERE code = ?');
        $findCountry = $db->prepare('SELECT id, code, name FROM countries WHERE id = ?');
        $saveCountry = $db->prepare(
            'INSERT INTO countries (id, code, name, capital, population, region, subregion, area, flag_url)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT(id) DO UPDATE SET code=excluded.code, name=excluded.name,
             capital=excluded.capital, population=excluded.population, region=excluded.region,
             subregion=excluded.subregion, area=excluded.area, flag_url=excluded.flag_url'
        );

        $findCity = $db->prepare('SELECT country_id FROM cities WHERE id = ?');
        $saveCity = $db->prepare(
            'INSERT INTO cities (id, name, country_id) VALUES (?, ?, ?)
             ON CONFLICT(id) DO UPDATE SET name=excluded.name'
        );

        foreach ($countries as $country) {
            $name = $country['names']['common'] ?? null;
            if (!is_string($name) || trim($name) === '') {
                throw new RuntimeException('У відповіді відсутня назва країни');
            }

            $code = $country['codes']['alpha_2'] ?? null;
            $code = is_string($code) && preg_match('/^[a-z]{2}$/i', $code) ? strtoupper($code) : null;
            $id = slug($name) ?: 'country-' . substr(sha1($name), 0, 8);

            if ($code !== null) {
                $byCode->execute([$code]);
                $existingId = $byCode->fetchColumn();
                if ($existingId !== false) {
                    $id = $existingId;
                }
            }

            $baseId = $id;
            $suffix = 1;
            while (true) {
                $findCountry->execute([$id]);
                $existing = $findCountry->fetch();
                if (!$existing || ($code !== null && $existing['code'] === $code) ||
                    ($code === null && $existing['code'] === null && $existing['name'] === $name)) {
                    break;
                }
                $id = $baseId . '-' . ($code ? strtolower($code) . '-' : '') . $suffix++;
            }

            $capitals = $country['capitals'] ?? [];
            $capitalNames = [];
            $mainCapital = null;
            foreach ($capitals as $capital) {
                $capitalName = $capital['name'] ?? null;
                if (!is_string($capitalName) || trim($capitalName) === '') continue;

                $capitalNames[] = $capitalName;
                if ($mainCapital === null || !empty($capital['primary']) || !empty($capital['attributes']['primary'])) {
                    $mainCapital = $capitalName;
                }
            }

            $saveCountry->execute([
                $id,
                $code,
                $name,
                $mainCapital,
                $country['population'] ?? null,
                $country['region'] ?? null,
                $country['subregion'] ?? null,
                $country['area']['kilometers'] ?? null,
                $country['flag']['url_png'] ?? null
            ]);

            foreach (array_unique($capitalNames) as $cityName) {
                $cityId = slug($cityName) ?: 'city-' . substr(sha1($cityName), 0, 8);
                $baseCityId = $cityId;
                $suffix = 1;
                while (true) {
                    $findCity->execute([$cityId]);
                    $existingCountry = $findCity->fetchColumn();
                    if ($existingCountry === false || $existingCountry === $id) break;
                    $cityId = $baseCityId . '-' . ($code ? strtolower($code) . '-' : '') . $suffix++;
                }
                $saveCity->execute([$cityId, $cityName, $id]);
            }
        }

        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function saveCountriesSql($db)
{
    $sql = "-- Data source: REST Countries API v5\nPRAGMA foreign_keys = ON;\n\n";
    $tables = [
        'countries' => 'id, code, name, capital, population, region, subregion, area, flag_url',
        'cities' => 'id, name, country_id'
    ];

    foreach ($tables as $table => $columns) {
        $schema = $db->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = '" . $table . "'")->fetchColumn();
        $sql .= $schema . ";\n\n";
    }

    $sql .= "BEGIN TRANSACTION;\n";
    foreach ($tables as $table => $columns) {
        $rows = $db->query("SELECT " . $columns . " FROM " . $table . " ORDER BY id");
        foreach ($rows as $row) {
            $values = [];
            foreach ($row as $value) {
                if ($value === null) {
                    $values[] = 'NULL';
                } elseif (is_int($value) || is_float($value)) {
                    $values[] = json_encode($value, JSON_THROW_ON_ERROR);
                } else {
                    $values[] = $db->quote($value);
                }
            }
            $sql .= "INSERT INTO " . $table . " (" . $columns . ") VALUES (" . implode(', ', $values) . ");\n";
        }
    }
    $sql .= "COMMIT;\n";

    $path = __DIR__ . '/countries.sql';
    $temp = tempnam(__DIR__, 'countries-');
    if ($temp === false) {
        throw new RuntimeException('Не вдалося підготувати файл SQL');
    }

    try {
        if (file_put_contents($temp, $sql, LOCK_EX) !== strlen($sql)) {
            throw new RuntimeException('Не вдалося записати countries.sql');
        }
        if (!rename($temp, $path)) {
            throw new RuntimeException('Не вдалося оновити countries.sql');
        }
    } finally {
        if (is_file($temp)) unlink($temp);
    }
}

if (PHP_SAPI === 'cli') {
    if (!in_array(($argv[1] ?? ''), ['import', 'init'], true)) {
        echo "Запуск імпорту: php index.php import\n";
        exit;
    }

    try {
        $db = connectDatabase();

        if (($argv[1] ?? '') === 'init' && (int) $db->query('SELECT COUNT(*) FROM countries')->fetchColumn() > 0) {
            echo "Countries are already saved in countries.sql." . PHP_EOL;
            exit;
        }

        $key = getenv('RESTCOUNTRIES_API_KEY');
        if (!$key) {
            echo "Введи API-ключ REST Countries: ";
            $key = trim((string) fgets(STDIN));
        }

        if ($key === '') {
            throw new RuntimeException('API-ключ не введено');
        }

        $countries = fetchCountries($key);
        importCountries($db, $countries);
        saveCountriesSql($db);
        echo 'Імпортовано країн: ' . count($countries) . PHP_EOL;
        echo 'Дані записано в countries.sql.' . PHP_EOL;
    } catch (Throwable $error) {
        fwrite(STDERR, 'Помилка: ' . $error->getMessage() . PHP_EOL);
        exit(1);
    }
    exit;
}

function sendJSON($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$requestPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$route = $_GET['route'] ?? (PHP_SAPI === 'cli-server' ? $requestPath : ($_SERVER['PATH_INFO'] ?? $requestPath));

if (!is_string($route)) {
    sendJSON(['error' => 'Некоректна адреса'], 400);
}

$route = rtrim($route, '/');

if (!isset($_GET['route']) && ($route === '' || $route === '/index.html' ||
        $route === '/index.php' || (substr($route, -10) === '/index.php' &&
        $route === ($_SERVER['SCRIPT_NAME'] ?? '')))) {
    if (!is_file(__DIR__ . '/index.html')) {
        header('Location: /mycountries/v1.1/getcountrieslist');
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/index.html');
    exit;
}

if (PHP_SAPI === 'cli-server' && !isset($_GET['route']) &&
        in_array($route, ['/style.css', '/script.js', '/animation.js'], true)) {
    return false;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    sendJSON(['error' => 'Дозволено лише GET'], 405);
}

$api = '/mycountries/v1.1';

try {
    $db = connectDatabase();

    if ($route === $api . '/getcountrieslist') {
        $countries = $db->query('SELECT id, name FROM countries ORDER BY name ASC');
        sendJSON($countries->fetchAll());
    }

    if ($route === $api . '/getcountries') {
        $countries = $db->query(
            'SELECT id, name, capital, population, region, area, flag_url FROM countries ORDER BY name ASC'
        );
        sendJSON($countries->fetchAll());
    }

    sendJSON(['error' => 'Адресу не знайдено'], 404);
} catch (Throwable $error) {
    sendJSON(['error' => 'Помилка роботи з базою даних'], 500);
}
