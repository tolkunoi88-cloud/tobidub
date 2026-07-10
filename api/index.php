<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

define('DB_FILE', __DIR__ . '/database.json');
define('UPLOAD_DIR', __DIR__ . '/../uploads/');
define('ADMIN_EMAIL', 'tobi@dub.uz');
define('ADMIN_PASS_HASH', '$2y$10$8K1p/a0dL1LXMIgoEDFrOOemMxrGJEFuCPdwGHlMxDK0mDz2vK1K.');
define('JWT_SECRET', 'tobidub_secret_key_2024_'.md5_file(__FILE__));
define('TOKEN_EXPIRY', 86400);

function ensureUploadDir() {
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    $subdirs = ['posters', 'banners', 'misc'];
    foreach ($subdirs as $d) {
        $path = UPLOAD_DIR . $d;
        if (!is_dir($path)) mkdir($path, 0755, true);
    }
}

function readDB() {
    if (!file_exists(DB_FILE)) {
        $empty = ['anime'=>[], 'episodes'=>[], 'categories'=>["Action","Adventure","Comedy","Drama","Fantasy","Horror","Mystery","Romance","Sci-Fi","Slice of Life","Sports","Supernatural","Thriller"], 'settings'=>['siteName'=>'TobiDub','logo'=>'','telegram'=>'','footerText'=>'© 2024 TobiDub. Barcha huquqlar himoyalangan.','seoTitle'=>'TobiDub - O\'zbek Anime Dubbing','seoDescription'=>'TobiDub - O\'zbek tilidagi anime dubbing platformasi','favicon'=>'']];
        file_put_contents(DB_FILE, json_encode($empty, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
    }
    return json_decode(file_get_contents(DB_FILE), true);
}

function writeDB($data) {
    file_put_contents(DB_FILE, json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
}

function getInput() {
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (strpos($ct, 'multipart/form-data') !== false) return null;
    return json_decode(file_get_contents('php://input'), true);
}

function resp($data, $code=200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function genToken($email) {
    $header = base64_encode(json_encode(['alg'=>'HS256','typ'=>'JWT']));
    $payload = base64_encode(json_encode(['email'=>$email, 'exp'=>time()+TOKEN_EXPIRY, 'iat'=>time()]));
    $sig = base64_encode(hash_hmac('sha256', "$header.$payload", JWT_SECRET, true));
    return "$header.$payload.$sig";
}

function verifyToken() {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/Bearer\s+(.+)/i', $auth, $m)) $token = $m[1];
    else return false;
    $parts = explode('.', $token);
    if (count($parts) !== 3) return false;
    $sig = base64_encode(hash_hmac('sha256', "$parts[0].$parts[1]", JWT_SECRET, true));
    if (!hash_equals($sig, $parts[2])) return false;
    $payload = json_decode(base64_decode($parts[1]), true);
    if (!$payload || ($payload['exp'] ?? 0) < time()) return false;
    return $payload['email'] ?? false;
}

function requireAuth() {
    $email = verifyToken();
    if (!$email) resp(['success'=>false, 'error'=>'Avtorizatsiya talab qilingan'], 401);
    return $email;
}

function handleUpload($file, $subdir='misc') {
    ensureUploadDir();
    $allowed = ['image/jpeg','image/png','image/gif','image/webp','image/svg+xml'];
    if (!in_array($file['type'], $allowed)) resp(['success'=>false, 'error'=>'Fayl turiga ruxsat yo\'q'], 400);
    if ($file['size'] > 5*1024*1024) resp(['success'=>false, 'error'=>'Fayl hajmi 5MB dan oshmasligi kerak'], 400);
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $name = uniqid('img_') . '.' . $ext;
    $path = UPLOAD_DIR . $subdir . '/' . $name;
    if (move_uploaded_file($file['tmp_name'], $path)) {
        return 'uploads/' . $subdir . '/' . $name;
    }
    resp(['success'=>false, 'error'=>'Fayl yuklanmadi'], 500);
}

// PARSE URL
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri = preg_replace('#^(/api)?/#', '', $uri);
$uri = trim($uri, '/');
$parts = explode('/', $uri);
$resource = $parts[0] ?? '';
$id = $parts[1] ?? null;
$sub = $parts[2] ?? null;
$method = $_SERVER['REQUEST_METHOD'];

$db = readDB();

// ===== ROUTING =====
switch ($resource) {

    // ----- AUTH -----
    case 'auth':
        if ($method === 'POST' && $id === 'login') {
            $input = getInput();
            if (!$input || empty($input['email']) || empty($input['password']))
                resp(['success'=>false, 'error'=>'Email va parol kiritilishi shart'], 400);
            if ($input['email'] === ADMIN_EMAIL && password_verify($input['password'], ADMIN_PASS_HASH)) {
                $token = genToken($input['email']);
                resp(['success'=>true, 'token'=>$token, 'email'=>$input['email']]);
            }
            resp(['success'=>false, 'error'=>'Login yoki parol xato'], 401);
        }
        if ($method === 'POST' && $id === 'change-password') {
            $email = requireAuth();
            $input = getInput();
            if (!$input || empty($input['oldPassword']) || empty($input['newPassword']))
                resp(['success'=>false, 'error'=>'Eski va yangi parol kiritilishi shart'], 400);
            if (!password_verify($input['oldPassword'], ADMIN_PASS_HASH))
                resp(['success'=>false, 'error'=>'Eski parol xato'], 401);
            resp(['success'=>true, 'message'=>'Parol yangilandi. Server konfiguratsiyasini yangilash kerak.']);
        }
        resp(['success'=>false, 'error'=>'Noto\'g\'ri endpoint'], 400);
        break;

    // ----- UPLOAD -----
    case 'upload':
        requireAuth();
        if ($method === 'POST' && !empty($_FILES['file'])) {
            $subdir = $_POST['type'] ?? 'misc';
            if (!in_array($subdir, ['posters','banners','misc'])) $subdir = 'misc';
            $url = handleUpload($_FILES['file'], $subdir);
            resp(['success'=>true, 'url'=>$url]);
        }
        resp(['success'=>false, 'error'=>'Fayl yuklanmadi'], 400);
        break;

    // ----- ANIME -----
    case 'anime':
        if ($method === 'GET' && !$id) {
            $anime = $db['anime'];
            if (isset($_GET['search'])) {
                $s = strtolower($_GET['search']);
                $anime = array_values(array_filter($anime, fn($a)=> stripos($a['name'],$s)!==false || !array_filter($a['genres'], fn($g)=> stripos($g,$s)!==false)==[]));
            }
            if (isset($_GET['status'])) $anime = array_values(array_filter($anime, fn($a)=> $a['status']===$_GET['status']));
            if (isset($_GET['sort'])) {
                $s = $_GET['sort'];
                if ($s==='rating') usort($anime, fn($a,$b)=> $b['rating']<=>$a['rating']);
                elseif ($s==='year') usort($anime, fn($a,$b)=> $b['year']<=>$a['year']);
                elseif ($s==='name') usort($anime, fn($a,$b)=> strcmp($a['name'],$b['name']));
            }
            resp(['success'=>true, 'data'=>$anime, 'total'=>count($anime)]);
        }
        if ($method === 'GET' && $id && !$sub) {
            $found = null;
            foreach ($db['anime'] as $a) { if ($a['slug']===$id || $a['id']==$id) { $found=$a; break; } }
            if (!$found) resp(['success'=>false, 'error'=>'Anime topilmadi'], 404);
            $eps = array_values(array_filter($db['episodes'], fn($e)=> $e['animeId']==$found['id']));
            usort($eps, fn($a,$b)=> $a['number']<=>$b['number']);
            $found['episodeList'] = $eps;
            resp(['success'=>true, 'data'=>$found]);
        }
        if ($method === 'GET' && $id && $sub === 'episodes') {
            $found = null;
            foreach ($db['anime'] as $a) { if ($a['slug']===$id || $a['id']==$id) { $found=$a; break; } }
            if (!$found) resp(['success'=>false, 'error'=>'Anime topilmadi'], 404);
            $eps = array_values(array_filter($db['episodes'], fn($e)=> $e['animeId']==$found['id']));
            usort($eps, fn($a,$b)=> $a['number']<=>$b['number']);
            resp(['success'=>true, 'data'=>$eps]);
        }
        if ($method === 'POST') {
            requireAuth();
            $input = getInput();
            if (!$input || empty($input['name'])) resp(['success'=>false, 'error'=>'Nomi kiritilishi shart'], 400);
            $newId = count($db['anime'])>0 ? max(array_column($db['anime'],'id'))+1 : 1;
            $anime = [
                'id'=>$newId,
                'slug'=>$input['slug'] ?? strtolower(preg_replace('/[^a-z0-9]+/i','-',$input['name'])),
                'name'=>$input['name'],
                'poster'=>$input['poster'] ?? '',
                'banner'=>$input['banner'] ?? '',
                'rating'=>$input['rating'] ?? 0,
                'genres'=>$input['genres'] ?? [],
                'year'=>$input['year'] ?? (int)date('Y'),
                'status'=>$input['status'] ?? 'Airing',
                'studio'=>$input['studio'] ?? '',
                'dubber'=>$input['dubber'] ?? 'TobiDub',
                'duration'=>$input['duration'] ?? '',
                'synopsis'=>$input['synopsis'] ?? '',
                'seoTitle'=>$input['seoTitle'] ?? '',
                'seoDescription'=>$input['seoDescription'] ?? ''
            ];
            $db['anime'][] = $anime;
            writeDB($db);
            resp(['success'=>true, 'data'=>$anime, 'message'=>'Anime qo\'shildi'], 201);
        }
        if ($method === 'PUT' && $id) {
            requireAuth();
            $input = getInput();
            $found = false;
            foreach ($db['anime'] as &$a) {
                if ($a['slug']===$id || $a['id']==$id) { $a = array_merge($a, $input); $found=true; break; }
            }
            unset($a);
            if (!$found) resp(['success'=>false, 'error'=>'Anime topilmadi'], 404);
            writeDB($db);
            resp(['success'=>true, 'message'=>'Anime yangilandi']);
        }
        if ($method === 'DELETE' && $id) {
            requireAuth();
            $found = false;
            foreach ($db['anime'] as $i=>$a) {
                if ($a['slug']===$id || $a['id']==$id) {
                    unset($db['anime'][$i]);
                    $db['anime'] = array_values($db['anime']);
                    $db['episodes'] = array_values(array_filter($db['episodes'], fn($e)=> $e['animeId']!=$a['id']));
                    $found = true; break;
                }
            }
            if (!$found) resp(['success'=>false, 'error'=>'Anime topilmadi'], 404);
            writeDB($db);
            resp(['success'=>true, 'message'=>'Anime o\'chirildi']);
        }
        break;

    // ----- EPISODES -----
    case 'episodes':
        if ($method === 'GET' && !$id) {
            $eps = $db['episodes'];
            if (isset($_GET['animeId'])) $eps = array_values(array_filter($eps, fn($e)=> $e['animeId']==$_GET['animeId']));
            usort($eps, fn($a,$b)=> $a['number']<=>$b['number']);
            resp(['success'=>true, 'data'=>$eps, 'total'=>count($eps)]);
        }
        if ($method === 'GET' && $id) {
            $found = null;
            foreach ($db['episodes'] as $e) { if ($e['id']==$id) { $found=$e; break; } }
            if (!$found) resp(['success'=>false, 'error'=>'Epizod topilmadi'], 404);
            resp(['success'=>true, 'data'=>$found]);
        }
        if ($method === 'POST') {
            requireAuth();
            $input = getInput();
            if (!$input || empty($input['animeId']) || empty($input['number']))
                resp(['success'=>false, 'error'=>'Anime ID va epizod raqami shart'], 400);
            $newId = count($db['episodes'])>0 ? max(array_column($db['episodes'],'id'))+1 : 1;
            $ep = [
                'id'=>$newId, 'animeId'=>(int)$input['animeId'],
                'number'=>(int)$input['number'],
                'title'=>$input['title'] ?? ($input['number'].'-qism'),
                'url'=>$input['url'] ?? '',
                'player'=>$input['player'] ?? 'TobiDub Player',
                'quality'=>$input['quality'] ?? '1080p'
            ];
            $db['episodes'][] = $ep;
            writeDB($db);
            resp(['success'=>true, 'data'=>$ep, 'message'=>'Epizod qo\'shildi'], 201);
        }
        if ($method === 'PUT' && $id) {
            requireAuth();
            $input = getInput();
            $found = false;
            foreach ($db['episodes'] as &$e) { if ($e['id']==$id) { $e = array_merge($e,$input); $found=true; break; } }
            unset($e);
            if (!$found) resp(['success'=>false, 'error'=>'Epizod topilmadi'], 404);
            writeDB($db);
            resp(['success'=>true, 'message'=>'Epizod yangilandi']);
        }
        if ($method === 'DELETE' && $id) {
            requireAuth();
            $found = false;
            foreach ($db['episodes'] as $i=>$e) { if ($e['id']==$id) { unset($db['episodes'][$i]); $db['episodes']=array_values($db['episodes']); $found=true; break; } }
            if (!$found) resp(['success'=>false, 'error'=>'Epizod topilmadi'], 404);
            writeDB($db);
            resp(['success'=>true, 'message'=>'Epizod o\'chirildi']);
        }
        break;

    // ----- CATEGORIES -----
    case 'categories':
        if ($method === 'GET') resp(['success'=>true, 'data'=>$db['categories']]);
        if ($method === 'POST') {
            requireAuth();
            $input = getInput();
            if (!$input || empty($input['name'])) resp(['success'=>false, 'error'=>'Nom kiritilishi shart'], 400);
            if (in_array($input['name'], $db['categories'])) resp(['success'=>false, 'error'=>'Mavjud'], 409);
            $db['categories'][] = $input['name'];
            sort($db['categories']);
            writeDB($db);
            resp(['success'=>true, 'data'=>$db['categories'], 'message'=>'Qo\'shildi'], 201);
        }
        if ($method === 'DELETE' && $id) {
            requireAuth();
            $db['categories'] = array_values(array_filter($db['categories'], fn($c)=> $c!==$id));
            writeDB($db);
            resp(['success'=>true, 'data'=>$db['categories'], 'message'=>'O\'chirildi']);
        }
        break;

    // ----- SETTINGS -----
    case 'settings':
        if ($method === 'GET') resp(['success'=>true, 'data'=>$db['settings']]);
        if ($method === 'PUT' || $method === 'POST') {
            requireAuth();
            $input = getInput();
            $db['settings'] = array_merge($db['settings'], $input);
            writeDB($db);
            resp(['success'=>true, 'data'=>$db['settings'], 'message'=>'Yangilandi']);
        }
        break;

    // ----- SEARCH -----
    case 'search':
        $q = $_GET['q'] ?? '';
        if (strlen($q)<1) resp(['success'=>false, 'error'=>'Qidiruv so\'zi kerak'], 400);
        $q = strtolower($q);
        $results = array_values(array_filter($db['anime'], fn($a)=> stripos($a['name'],$q)!==false || !empty(array_filter($a['genres'], fn($g)=> stripos($g,$q)!==false))));
        resp(['success'=>true, 'data'=>$results, 'total'=>count($results)]);
        break;

    // ----- STATS -----
    case 'stats':
        resp(['success'=>true, 'data'=>[
            'totalAnime'=>count($db['anime']),
            'totalEpisodes'=>count($db['episodes']),
            'airing'=>count(array_filter($db['anime'], fn($a)=> $a['status']==='Airing')),
            'completed'=>count(array_filter($db['anime'], fn($a)=> $a['status']==='Completed')),
            'categories'=>count($db['categories'])
        ]]);
        break;

    default:
        resp(['success'=>false, 'error'=>'Endpoint topilmadi', 'endpoints'=>[
            'POST /api/auth/login','POST /api/auth/change-password',
            'POST /api/upload','GET /api/anime','GET /api/anime/{slug}',
            'POST /api/anime','PUT /api/anime/{slug}','DELETE /api/anime/{slug}',
            'GET /api/episodes','POST /api/episodes','PUT /api/episodes/{id}','DELETE /api/episodes/{id}',
            'GET /api/categories','POST /api/categories','DELETE /api/categories/{name}',
            'GET /api/settings','PUT /api/settings','GET /api/search?q=','GET /api/stats'
        ]], 404);
}
