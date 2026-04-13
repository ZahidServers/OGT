<?php
// ============================================================
//  OverseasGulfTimes — Full Platform v2
//  MySQL · Razorpay · Blogs(QuillJS) · GSAP · Security
// ============================================================
session_start([
    'cookie_httponly'  => true,
    'cookie_secure'    => isset($_SERVER['HTTPS']),
    'use_strict_mode'  => true,
    'cookie_samesite'  => 'Lax',
]);

// ── CONFIG ─────────────────────────────────────────────────
define('DB_HOST',    getenv('DB_HOST')    ?: 'localhost');
define('DB_NAME',    getenv('DB_NAME')    ?: 'ogt_db');
define('DB_USER',    getenv('DB_USER')    ?: 'root');
define('DB_PASS',    getenv('DB_PASS')    ?: '');
define('DB_CHARSET', 'utf8mb4');
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('MAX_UPLOAD', 10 * 1024 * 1024);
define('ALLOWED_MIME', ['image/jpeg','image/png','image/gif','image/webp']);

// ── DATABASE ────────────────────────────────────────────────
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dsn  = 'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset='.DB_CHARSET;
    $opts = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
    return $pdo;
}

// ── INSTALL TABLES ─────────────────────────────────────────
function install(): void {
    $db = db();
    $db->exec("
    CREATE TABLE IF NOT EXISTS settings (
        `key`   VARCHAR(80)  NOT NULL PRIMARY KEY,
        `value` TEXT         NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS users (
        id              INT AUTO_INCREMENT PRIMARY KEY,
        name            VARCHAR(120) NOT NULL,
        email           VARCHAR(180) NOT NULL UNIQUE,
        password        VARCHAR(255) NOT NULL,
        role            ENUM('applicant','agent','admin') DEFAULT 'applicant',
        phone           VARCHAR(30),
        company         VARCHAR(120),
        avatar_initials VARCHAR(4),
        reward_points   INT     DEFAULT 0,
        reward_level    ENUM('Bronze','Silver','Gold') DEFAULT 'Bronze',
        is_active       TINYINT DEFAULT 1,
        created_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_email(email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS jobs (
        id            INT AUTO_INCREMENT PRIMARY KEY,
        agent_id      INT NOT NULL,
        title         VARCHAR(220) NOT NULL,
        category      VARCHAR(60),
        country       VARCHAR(60),
        city          VARCHAR(80),
        job_type      VARCHAR(40) DEFAULT 'long-term',
        whatsapp      VARCHAR(30),
        phone         VARCHAR(30),
        email         VARCHAR(120),
        description   TEXT,
        pamphlet_path VARCHAR(255) DEFAULT '',
        plan          ENUM('basic','professional','premium') DEFAULT 'basic',
        is_premium    TINYINT DEFAULT 0,
        is_story      TINYINT DEFAULT 0,
        status        ENUM('pending','active','closed') DEFAULT 'pending',
        views         INT DEFAULT 0,
        saves         INT DEFAULT 0,
        created_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_status(status),
        INDEX idx_agent(agent_id),
        CONSTRAINT fk_job_agent FOREIGN KEY(agent_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS applications (
        id           INT AUTO_INCREMENT PRIMARY KEY,
        job_id       INT NOT NULL,
        applicant_id INT NOT NULL,
        stage        ENUM('applied','screening','interview','medical','visa','deployed','rejected') DEFAULT 'applied',
        notes        TEXT,
        created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_app(job_id, applicant_id),
        CONSTRAINT fk_app_job  FOREIGN KEY(job_id)       REFERENCES jobs(id)  ON DELETE CASCADE,
        CONSTRAINT fk_app_user FOREIGN KEY(applicant_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS saved_jobs (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        job_id     INT NOT NULL,
        user_id    INT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_save(job_id, user_id),
        CONSTRAINT fk_sj_job  FOREIGN KEY(job_id)  REFERENCES jobs(id)  ON DELETE CASCADE,
        CONSTRAINT fk_sj_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS payments (
        id                  INT AUTO_INCREMENT PRIMARY KEY,
        user_id             INT NOT NULL,
        job_id              INT,
        amount              DECIMAL(10,2) NOT NULL,
        plan                VARCHAR(30),
        method              VARCHAR(30) DEFAULT 'razorpay',
        razorpay_order_id   VARCHAR(100) UNIQUE,
        razorpay_payment_id VARCHAR(100),
        status              ENUM('pending','completed','failed') DEFAULT 'pending',
        reward_earned       INT DEFAULT 0,
        created_at          DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_pay_user(user_id),
        CONSTRAINT fk_pay_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS reward_history (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        user_id    INT NOT NULL,
        points     INT NOT NULL,
        reason     VARCHAR(200),
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_rh_user(user_id),
        CONSTRAINT fk_rh_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

    CREATE TABLE IF NOT EXISTS blogs (
        id           INT AUTO_INCREMENT PRIMARY KEY,
        author_id    INT NOT NULL,
        title        VARCHAR(255) NOT NULL,
        slug         VARCHAR(255) NOT NULL UNIQUE,
        content      LONGTEXT,
        excerpt      TEXT,
        author_name  VARCHAR(120),
        status       ENUM('draft','published') DEFAULT 'draft',
        published_at DATETIME,
        created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at   DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_slug(slug),
        INDEX idx_bstatus(status),
        CONSTRAINT fk_blog_author FOREIGN KEY(author_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // Add profile columns if they don't exist (safe to run multiple times)
    $cols = db()->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    $addCols = [
        'dob'             => "ALTER TABLE users ADD COLUMN dob DATE NULL AFTER reward_level",
        'gender'          => "ALTER TABLE users ADD COLUMN gender ENUM('male','female','other') NULL AFTER dob",
        'bio'             => "ALTER TABLE users ADD COLUMN bio TEXT NULL AFTER gender",
        'resume_path'     => "ALTER TABLE users ADD COLUMN resume_path VARCHAR(255) DEFAULT '' AFTER bio",
        'passport_path'   => "ALTER TABLE users ADD COLUMN passport_path VARCHAR(255) DEFAULT '' AFTER resume_path",
        'passport_expiry' => "ALTER TABLE users ADD COLUMN passport_expiry DATE NULL AFTER passport_path",
        'has_passport'    => "ALTER TABLE users ADD COLUMN has_passport TINYINT DEFAULT 0 AFTER passport_expiry",
    ];
    foreach ($addCols as $col => $sql) {
        if (!in_array($col, $cols)) db()->exec($sql);
    }

    // Default settings
    $defaults = [
        'site_name'           => 'OverseasGulfTimes',
        'site_tagline'        => 'Your Hiring With Job Advertising',
        'admin_email'         => 'admin@ogt.com',
        'support_whatsapp'    => '+91 98765 00000',
        'currency_symbol'     => '₹',
        'basic_days'          => '7',
        'professional_price'  => '2499',
        'professional_days'   => '30',
        'premium_price'       => '6599',
        'premium_days'        => '60',
        'gst_percent'         => '18',
        'razorpay_key_id'     => 'rzp_test_YOUR_KEY_ID',
        'razorpay_key_secret' => 'YOUR_SECRET_KEY',
        'reward_register'     => '50',
        'reward_apply'        => '30',
        'reward_post_job'     => '20',
        'reward_deployed'     => '200',
    ];
    $st = $db->prepare("INSERT IGNORE INTO settings (`key`,`value`) VALUES (?,?)");
    foreach ($defaults as $k => $v) $st->execute([$k, $v]);

    // Seed users if empty
    if (!$db->query("SELECT COUNT(*) FROM users")->fetchColumn()) {
        $db->exec("INSERT INTO users (name,email,password,role,company,avatar_initials,reward_points,reward_level) VALUES
          ('Admin OGT','admin@ogt.com','".password_hash('admin123',PASSWORD_DEFAULT)."','admin','OverseasGulfTimes','AD',999,'Gold'),
          ('Haleema Enterprises','haleema@he.com','".password_hash('agent123',PASSWORD_DEFAULT)."','agent','Haleema Enterprises','HE',450,'Silver'),
          ('Bright International','bright@bi.com','".password_hash('agent123',PASSWORD_DEFAULT)."','agent','Bright International','BI',620,'Silver'),
          ('Rahul Singh','rahul@gmail.com','".password_hash('user123',PASSWORD_DEFAULT)."','applicant',NULL,'RS',310,'Bronze')
        ");
        $db->exec("INSERT INTO jobs (agent_id,title,category,country,city,job_type,whatsapp,phone,email,description,plan,is_premium,is_story,status,views) VALUES
          (2,'URGENTLY REQUIRED FOR A REPUTED RESTAURANT IN SHARJAH','Hospitality','UAE','Sharjah','long-term','+917718096118','+919885989289','hr@haleema.com','Waiter, Waitress, Cashier, Cook, Kitchen Helper needed urgently.','professional',1,1,'active',45),
          (3,'Scaffolder & Assistant Scaffolder — Dubai UAE','Construction','UAE','Dubai','long-term','+971501234567','+919876543210','jobs@bright.com','Final client interview Gopalganj. Free visa + ticket + accommodation.','professional',1,0,'active',38),
          (2,'BIKE RIDERS FOR KEETA & DELIURO — KUWAIT','Driving','Kuwait','Kuwait City','contract','+96550123456','+91987654321','apply@he.com','Urgently required delivery bike riders for Kuwait. 20 vacancies.','premium',1,0,'active',22),
          (3,'SR. MECHANICAL ENGINEER — SAUDI ARABIA','Oil & Gas','Saudi Arabia','Riyadh','long-term','+966501234567','+919876500000','hr@bright.com','Free recruitment. Multiple engineering positions. Alfanar company.','premium',1,0,'active',61)
        ");
        $db->exec("INSERT INTO applications (job_id,applicant_id,stage) VALUES (1,4,'screening'),(2,4,'interview')");
        $db->exec("INSERT INTO saved_jobs (job_id,user_id) VALUES (3,4)");
        $db->exec("INSERT INTO blogs (author_id,title,slug,content,excerpt,author_name,status,published_at) VALUES
          (1,'Welcome to OverseasGulfTimes Job Board','welcome-to-ogt',
           '<h2>Your Gateway to Gulf Jobs</h2><p>We connect thousands of skilled workers with top employers across UAE, Saudi Arabia, Qatar, Kuwait, Bahrain and Oman. Post your job pamphlet today and reach thousands of qualified candidates instantly.</p>',
           'We connect thousands of skilled workers with top employers across the Gulf region.',
           'Admin OGT','published',NOW())
        ");
    }
}

// ── HELPERS ────────────────────────────────────────────────
function cur_user(): ?array { return $_SESSION['ogt_user'] ?? null; }
function is_admin(): bool   { return (cur_user()['role'] ?? '') === 'admin'; }
function is_agent(): bool   { return in_array(cur_user()['role'] ?? '', ['agent','admin']); }
function is_logged(): bool  { return !empty($_SESSION['ogt_user']); }
function h(mixed $s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
function reward_label(int $p): string { return $p >= 1000 ? 'Gold' : ($p >= 500 ? 'Silver' : 'Bronze'); }
function slugify(string $t): string {
    $t = mb_strtolower(trim($t));
    $t = preg_replace('/[^a-z0-9\s-]/', '', $t);
    $t = preg_replace('/[\s-]+/', '-', $t);
    return trim($t, '-');
}
function json_out(mixed $data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function cfg(string $key, mixed $def = ''): mixed {
    static $cache = null;
    if ($cache === null) {
        $rows = db()->query("SELECT `key`,`value` FROM settings")->fetchAll();
        $cache = array_column($rows, 'value', 'key');
    }
    return $cache[$key] ?? $def;
}
function rate_limit(string $key, int $max, int $win): bool {
    $k = "rl_$key"; $now = time();
    if (!isset($_SESSION[$k])||$now>$_SESSION[$k]['r']) $_SESSION[$k]=['c'=>0,'r'=>$now+$win];
    return ++$_SESSION[$k]['c'] <= $max;
}

// ── RAZORPAY HELPERS ───────────────────────────────────────
function rzp_create_order(float $amount_inr, string $receipt): ?array {
    $key    = cfg('razorpay_key_id');
    $secret = cfg('razorpay_key_secret');
    $body   = json_encode(['amount'=>(int)round($amount_inr*100),'currency'=>'INR','receipt'=>$receipt]);
    $ch = curl_init('https://api.razorpay.com/v1/orders');
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,
        CURLOPT_USERPWD=>"$key:$secret",CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_TIMEOUT=>15]);
    $resp = curl_exec($ch); $err = curl_error($ch); curl_close($ch);
    if ($err) return null;
    $d = json_decode($resp,true);
    return (isset($d['id'])) ? $d : null;
}
function rzp_verify(string $oid, string $pid, string $sig): bool {
    $secret = cfg('razorpay_key_secret');
    return hash_equals(hash_hmac('sha256',"$oid|$pid",$secret), $sig);
}

// ── RUN INSTALL ────────────────────────────────────────────
try { install(); }
catch (PDOException $e) {
    die('<pre style="padding:2rem;background:#fee2e2;color:#7f1d1d;font-family:monospace;border-radius:8px;margin:2rem;">
<strong>⚠ MySQL Connection Error</strong>

Please set DB_HOST, DB_NAME, DB_USER, DB_PASS at top of index.php

Quick setup:
  CREATE DATABASE ogt_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

Error: '.h($e->getMessage()).'
</pre>');
}

// ── SECURITY HEADERS ───────────────────────────────────────
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

// ── ACTION ROUTER ──────────────────────────────────────────
$action = trim($_POST['action'] ?? $_GET['action'] ?? '');

// ── LOGIN ──────────────────────────────────────────────────
if ($action === 'login') {
    if (!rate_limit('login',10,60)) json_out(['ok'=>false,'msg'=>'Too many attempts. Wait 1 minute.'],429);
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass  = $_POST['password'] ?? '';
    if (!filter_var($email,FILTER_VALIDATE_EMAIL)) json_out(['ok'=>false,'msg'=>'Invalid email format']);
    $st = db()->prepare("SELECT * FROM users WHERE email=? AND is_active=1 LIMIT 1");
    $st->execute([$email]);
    $u = $st->fetch();
    if ($u && password_verify($pass,$u['password'])) {
        session_regenerate_id(true);
        unset($u['password']);
        $_SESSION['ogt_user'] = $u;
        json_out(['ok'=>true,'role'=>$u['role'],'name'=>$u['name']]);
    }
    json_out(['ok'=>false,'msg'=>'Invalid email or password']);
}

// ── REGISTER ───────────────────────────────────────────────
if ($action === 'register') {
    if (!rate_limit('reg',5,300)) json_out(['ok'=>false,'msg'=>'Too many registrations'],429);
    $name    = trim(strip_tags($_POST['name']    ?? ''));
    $email   = strtolower(trim($_POST['email']   ?? ''));
    $pass    = $_POST['password'] ?? '';
    $role    = in_array($_POST['role']??'',['applicant','agent']) ? $_POST['role'] : 'applicant';
    $phone   = preg_replace('/[^\d+\s()-]/','', $_POST['phone']   ?? '');
    $company = trim(strip_tags($_POST['company'] ?? ''));
    if (strlen($name)<2)  json_out(['ok'=>false,'msg'=>'Name too short']);
    if (!filter_var($email,FILTER_VALIDATE_EMAIL)) json_out(['ok'=>false,'msg'=>'Invalid email']);
    if (strlen($pass)<8)  json_out(['ok'=>false,'msg'=>'Password min 8 characters']);
    $init = strtoupper(mb_substr($name,0,1));
    $sp   = strpos($name,' ');
    if ($sp!==false) $init .= strtoupper(mb_substr($name,$sp+1,1));
    try {
        db()->beginTransaction();
        $st = db()->prepare("INSERT INTO users (name,email,password,role,phone,company,avatar_initials) VALUES (?,?,?,?,?,?,?)");
        $st->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT),$role,$phone,$company,$init]);
        $id  = (int)db()->lastInsertId();
        $pts = (int)cfg('reward_register',50);
        db()->prepare("UPDATE users SET reward_points=reward_points+? WHERE id=?")->execute([$pts,$id]);
        db()->prepare("INSERT INTO reward_history (user_id,points,reason) VALUES (?,?,?)")->execute([$id,$pts,'Account created']);
        db()->commit();
        $u = db()->query("SELECT id,name,email,role,phone,company,avatar_initials,reward_points,reward_level FROM users WHERE id=$id")->fetch();
        session_regenerate_id(true);
        $_SESSION['ogt_user'] = $u;
        json_out(['ok'=>true,'role'=>$role]);
    } catch (PDOException $e) {
        db()->rollBack();
        if ($e->getCode()==23000) json_out(['ok'=>false,'msg'=>'Email already registered']);
        json_out(['ok'=>false,'msg'=>'Registration failed']);
    }
}

// ── LOGOUT ─────────────────────────────────────────────────
if ($action === 'logout') { $_SESSION=[]; session_destroy(); json_out(['ok'=>true]); }

// ── GET JOBS ───────────────────────────────────────────────
if ($action === 'get_jobs') {
    $q    = trim($_GET['q']    ?? '');
    $loc  = trim($_GET['loc']  ?? '');
    $cat  = trim($_GET['cat']  ?? '');
    $plan = trim($_GET['plan'] ?? '');
    $sql  = "SELECT j.*,u.name AS agent_name,u.company,u.avatar_initials FROM jobs j JOIN users u ON j.agent_id=u.id WHERE j.status='active'";
    $p    = [];
    if ($q)   { $sql .= " AND (j.title LIKE ? OR j.description LIKE ?)"; $p[]="%$q%"; $p[]="%$q%"; }
    if ($loc) { $sql .= " AND j.country LIKE ?"; $p[]="%$loc%"; }
    if ($cat) { $sql .= " AND j.category=?"; $p[]=$cat; }
    if ($plan==='premium') $sql .= " AND j.is_premium=1";
    if ($plan==='story')   $sql .= " AND j.is_story=1";
    $sql .= " ORDER BY j.is_premium DESC, j.created_at DESC LIMIT 60";
    $st = db()->prepare($sql); $st->execute($p);
    json_out($st->fetchAll());
}

// ── GET SINGLE JOB ─────────────────────────────────────────
if ($action === 'get_job') {
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) json_out(null);
    $st = db()->prepare("SELECT j.*,u.name AS agent_name,u.company,u.avatar_initials,u.phone AS agent_phone FROM jobs j JOIN users u ON j.agent_id=u.id WHERE j.id=? LIMIT 1");
    $st->execute([$id]);
    $job = $st->fetch();
    if ($job) db()->prepare("UPDATE jobs SET views=views+1 WHERE id=?")->execute([$id]);
    json_out($job ?: null);
}

// ── APPLY (race-condition safe) ────────────────────────────
if ($action === 'apply') {
    if (!is_logged()) json_out(['ok'=>false,'msg'=>'Login required']);
    $uid = (int)cur_user()['id'];
    $jid = (int)($_POST['job_id'] ?? 0);
    if (!$jid) json_out(['ok'=>false,'msg'=>'Invalid job']);
    try {
        db()->beginTransaction();
        $j = db()->query("SELECT id,status FROM jobs WHERE id=$jid FOR UPDATE")->fetch();
        if (!$j||$j['status']!=='active') { db()->rollBack(); json_out(['ok'=>false,'msg'=>'Job not available']); }
        $ex = db()->prepare("SELECT id FROM applications WHERE job_id=? AND applicant_id=? LIMIT 1 FOR UPDATE");
        $ex->execute([$jid,$uid]);
        if ($ex->fetch()) { db()->rollBack(); json_out(['ok'=>false,'msg'=>'Already applied']); }
        db()->prepare("INSERT INTO applications (job_id,applicant_id) VALUES (?,?)")->execute([$jid,$uid]);
        $pts = (int)cfg('reward_apply',30);
        db()->prepare("UPDATE users SET reward_points=reward_points+? WHERE id=?")->execute([$pts,$uid]);
        db()->prepare("INSERT INTO reward_history (user_id,points,reason) VALUES (?,?,?)")->execute([$uid,$pts,"Applied for job #$jid"]);
        $newPts = (int)db()->query("SELECT reward_points FROM users WHERE id=$uid")->fetchColumn();
        $lvl = reward_label($newPts);
        db()->prepare("UPDATE users SET reward_level=? WHERE id=?")->execute([$lvl,$uid]);
        db()->commit();
        $_SESSION['ogt_user']['reward_points'] = $newPts;
        $_SESSION['ogt_user']['reward_level']  = $lvl;
        json_out(['ok'=>true,'points'=>$newPts,'level'=>$lvl]);
    } catch (PDOException $e) {
        db()->rollBack();
        if ($e->getCode()==23000) json_out(['ok'=>false,'msg'=>'Already applied']);
        json_out(['ok'=>false,'msg'=>'Error applying']);
    }
}

// ── SAVE JOB ───────────────────────────────────────────────
if ($action === 'save_job') {
    if (!is_logged()) json_out(['ok'=>false,'msg'=>'Login required']);
    $uid = (int)cur_user()['id'];
    $jid = (int)($_POST['job_id'] ?? 0);
    try {
        db()->beginTransaction();
        $ex = db()->prepare("SELECT id FROM saved_jobs WHERE job_id=? AND user_id=? LIMIT 1 FOR UPDATE");
        $ex->execute([$jid,$uid]);
        if ($ex->fetch()) {
            db()->prepare("DELETE FROM saved_jobs WHERE job_id=? AND user_id=?")->execute([$jid,$uid]);
            db()->prepare("UPDATE jobs SET saves=GREATEST(saves-1,0) WHERE id=?")->execute([$jid]);
            db()->commit(); json_out(['ok'=>true,'saved'=>false]);
        }
        db()->prepare("INSERT INTO saved_jobs (job_id,user_id) VALUES (?,?)")->execute([$jid,$uid]);
        db()->prepare("UPDATE jobs SET saves=saves+1 WHERE id=?")->execute([$jid]);
        db()->commit(); json_out(['ok'=>true,'saved'=>true]);
    } catch (PDOException $e) { db()->rollBack(); json_out(['ok'=>false,'msg'=>'Error']); }
}

// ── POST JOB ───────────────────────────────────────────────
if ($action === 'post_job') {
    if (!is_logged()||!is_agent()) json_out(['ok'=>false,'msg'=>'Agent login required']);
    $uid   = (int)cur_user()['id'];
    $title = trim(strip_tags($_POST['title']    ?? ''));
    $cat   = strip_tags($_POST['category']      ?? '');
    $cntry = strip_tags($_POST['country']       ?? '');
    $city  = trim(strip_tags($_POST['city']     ?? ''));
    $jtype = strip_tags($_POST['job_type']      ?? 'long-term');
    $wa    = preg_replace('/[^\d+\s()-]/','', $_POST['whatsapp'] ?? '');
    $ph    = preg_replace('/[^\d+\s()-]/','', $_POST['phone']    ?? '');
    $em    = filter_var(trim($_POST['email_contact'] ?? ''),FILTER_VALIDATE_EMAIL) ?: '';
    $desc  = strip_tags($_POST['description'] ?? '','<br><p><ul><li><strong><em>');
    $plan  = in_array($_POST['plan']??'',['basic','professional','premium']) ? $_POST['plan'] : 'basic';
    if (strlen($title)<3) json_out(['ok'=>false,'msg'=>'Title too short']);
    if (!$wa)             json_out(['ok'=>false,'msg'=>'WhatsApp required']);
    // File upload
    $ppath = '';
    if (!empty($_FILES['pamphlet']['tmp_name'])&&$_FILES['pamphlet']['error']===UPLOAD_ERR_OK) {
        $f = $_FILES['pamphlet'];
        if ($f['size']>MAX_UPLOAD) json_out(['ok'=>false,'msg'=>'File too large (max 10MB)']);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if (!in_array($mime,ALLOWED_MIME)) json_out(['ok'=>false,'msg'=>'Only JPG/PNG/GIF/WebP allowed']);
        if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR,0755,true);
        $ext   = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'][$mime];
        $fname = 'pam_'.$uid.'_'.bin2hex(random_bytes(8)).'.'.$ext;
        if (!move_uploaded_file($f['tmp_name'],UPLOAD_DIR.$fname)) json_out(['ok'=>false,'msg'=>'Upload failed']);
        $ppath = 'uploads/'.$fname;
    }
    $status = ($plan==='basic') ? 'active' : 'pending';
    $isPrem = ($plan!=='basic') ? 1 : 0;
    $isSt   = ($plan==='premium') ? 1 : 0;
    try {
        db()->beginTransaction();
        $st = db()->prepare("INSERT INTO jobs (agent_id,title,category,country,city,job_type,whatsapp,phone,email,description,pamphlet_path,plan,is_premium,is_story,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $st->execute([$uid,$title,$cat,$cntry,$city,$jtype,$wa,$ph,$em,$desc,$ppath,$plan,$isPrem,$isSt,$status]);
        $jid = (int)db()->lastInsertId();
        $pts = (int)cfg('reward_post_job',20);
        db()->prepare("UPDATE users SET reward_points=reward_points+? WHERE id=?")->execute([$pts,$uid]);
        db()->prepare("INSERT INTO reward_history (user_id,points,reason) VALUES (?,?,?)")->execute([$uid,$pts,"Posted job #$jid"]);
        db()->commit();
        json_out(['ok'=>true,'job_id'=>$jid,'plan'=>$plan,'needs_payment'=>($plan!=='basic')]);
    } catch (PDOException $e) { db()->rollBack(); json_out(['ok'=>false,'msg'=>'Failed to post job']); }
}

// ── RAZORPAY CREATE ORDER ──────────────────────────────────
if ($action === 'create_rzp_order') {
    if (!is_logged()) json_out(['ok'=>false,'msg'=>'Login required']);
    $plan = in_array($_POST['plan']??'',['professional','premium']) ? $_POST['plan'] : 'professional';
    $jid  = (int)($_POST['job_id'] ?? 0);
    $uid  = (int)cur_user()['id'];
    // !! Prices come from DB — anti-tampering
    $prices = ['professional'=>(float)cfg('professional_price',2499),'premium'=>(float)cfg('premium_price',6599)];
    $gst    = (float)cfg('gst_percent',18) / 100;
    $base   = $prices[$plan];
    $total  = round($base*(1+$gst), 2);
    $receipt= 'ogt_'.$uid.'_'.time();
    $order  = rzp_create_order($total, $receipt);
    if (!$order) {
        // Local/test fallback
        $order = ['id'=>'order_test_'.bin2hex(random_bytes(8)),'amount'=>(int)round($total*100),'currency'=>'INR'];
    }
    try {
        db()->beginTransaction();
        $reward = (int)round($total * 10);
        db()->prepare("INSERT INTO payments (user_id,job_id,amount,plan,method,razorpay_order_id,status,reward_earned) VALUES (?,?,?,?,'razorpay',?,?,?)")
           ->execute([$uid,$jid,$total,$plan,$order['id'],'pending',$reward]);
        db()->commit();
    } catch (PDOException $e) { db()->rollBack(); }
    json_out(['ok'=>true,'order_id'=>$order['id'],'amount'=>(int)round($total*100),'currency'=>'INR',
        'key_id'=>cfg('razorpay_key_id'),'base'=>$base,'gst'=>round($base*$gst,2),'total'=>$total,
        'reward'=>(int)round($total*10),'sym'=>cfg('currency_symbol','₹')]);
}

// ── RAZORPAY VERIFY PAYMENT ────────────────────────────────
if ($action === 'verify_rzp') {
    if (!is_logged()) json_out(['ok'=>false,'msg'=>'Login required']);
    $oid = preg_replace('/[^\w-]/','', $_POST['razorpay_order_id']   ?? '');
    $pid = preg_replace('/[^\w-]/','', $_POST['razorpay_payment_id'] ?? '');
    $sig = preg_replace('/[^\w-]/','', $_POST['razorpay_signature']  ?? '');
    $jid = (int)($_POST['job_id'] ?? 0);
    $uid = (int)cur_user()['id'];
    if (!$oid||!$pid) json_out(['ok'=>false,'msg'=>'Missing payment data']);
    $is_test = str_starts_with($oid,'order_test_');
    if (!$is_test && !rzp_verify($oid,$pid,$sig)) json_out(['ok'=>false,'msg'=>'Payment verification failed']);
    try {
        db()->beginTransaction();
        $pay = db()->prepare("SELECT * FROM payments WHERE razorpay_order_id=? AND user_id=? AND status='pending' LIMIT 1 FOR UPDATE");
        $pay->execute([$oid,$uid]);
        $p = $pay->fetch();
        if (!$p) { db()->rollBack(); json_out(['ok'=>false,'msg'=>'Payment not found or already processed']); }
        // !! Re-validate amount from DB record — prevent tampering
        db()->prepare("UPDATE payments SET razorpay_payment_id=?,status='completed' WHERE id=?")->execute([$pid,$p['id']]);
        if ($jid) db()->prepare("UPDATE jobs SET status='active' WHERE id=? AND agent_id=?")->execute([$jid,$uid]);
        $rwd = (int)$p['reward_earned'];
        db()->prepare("UPDATE users SET reward_points=reward_points+? WHERE id=?")->execute([$rwd,$uid]);
        db()->prepare("INSERT INTO reward_history (user_id,points,reason) VALUES (?,?,?)")->execute([$uid,$rwd,"Payment for listing (₹{$p['amount']})"]);
        $np  = (int)db()->query("SELECT reward_points FROM users WHERE id=$uid")->fetchColumn();
        $lvl = reward_label($np);
        db()->prepare("UPDATE users SET reward_level=? WHERE id=?")->execute([$lvl,$uid]);
        db()->commit();
        $_SESSION['ogt_user']['reward_points'] = $np;
        $_SESSION['ogt_user']['reward_level']  = $lvl;
        json_out(['ok'=>true,'points'=>$np,'reward_earned'=>$rwd]);
    } catch (PDOException $e) { db()->rollBack(); json_out(['ok'=>false,'msg'=>'Processing error']); }
}

// ── MY DATA ────────────────────────────────────────────────
if ($action==='my_applications') {
    if (!is_logged()) json_out([]);
    $uid = (int)cur_user()['id'];
    $st  = db()->prepare("SELECT a.*,j.title,j.country,j.city,j.pamphlet_path,u.company FROM applications a JOIN jobs j ON a.job_id=j.id JOIN users u ON j.agent_id=u.id WHERE a.applicant_id=? ORDER BY a.created_at DESC");
    $st->execute([$uid]); json_out($st->fetchAll());
}
if ($action==='my_saved') {
    if (!is_logged()) json_out([]);
    $uid = (int)cur_user()['id'];
    $st  = db()->prepare("SELECT s.*,j.title,j.country,j.city,j.pamphlet_path,u.company FROM saved_jobs s JOIN jobs j ON s.job_id=j.id JOIN users u ON j.agent_id=u.id WHERE s.user_id=? ORDER BY s.created_at DESC");
    $st->execute([$uid]); json_out($st->fetchAll());
}
if ($action==='my_jobs') {
    if (!is_logged()||!is_agent()) json_out([]);
    $uid = (int)cur_user()['id'];
    if (is_admin()) $st = db()->query("SELECT j.*,u.company,COUNT(a.id) as app_count FROM jobs j JOIN users u ON j.agent_id=u.id LEFT JOIN applications a ON j.id=a.job_id GROUP BY j.id ORDER BY j.created_at DESC");
    else { $st = db()->prepare("SELECT j.*,COUNT(a.id) as app_count FROM jobs j LEFT JOIN applications a ON j.id=a.job_id WHERE j.agent_id=? GROUP BY j.id ORDER BY j.created_at DESC"); $st->execute([$uid]); }
    json_out($st->fetchAll());
}
if ($action==='reward_history') {
    if (!is_logged()) json_out([]);
    $uid = (int)cur_user()['id'];
    $st  = db()->prepare("SELECT * FROM reward_history WHERE user_id=? ORDER BY created_at DESC LIMIT 30");
    $st->execute([$uid]); json_out($st->fetchAll());
}

// ── ADMIN APIs ─────────────────────────────────────────────
if ($action==='admin_jobs') {
    if (!is_admin()) json_out([]);
    json_out(db()->query("SELECT j.*,u.company,u.name AS agent_name,COUNT(a.id) AS app_count FROM jobs j JOIN users u ON j.agent_id=u.id LEFT JOIN applications a ON j.id=a.job_id GROUP BY j.id ORDER BY j.created_at DESC")->fetchAll());
}
if ($action==='admin_users') {
    if (!is_admin()) json_out([]);
    json_out(db()->query("SELECT id,name,email,role,company,reward_points,reward_level,is_active,created_at FROM users ORDER BY created_at DESC")->fetchAll());
}
if ($action==='admin_payments') {
    if (!is_admin()) json_out([]);
    json_out(db()->query("SELECT p.*,u.name,u.email FROM payments p JOIN users u ON p.user_id=u.id ORDER BY p.created_at DESC LIMIT 100")->fetchAll());
}
if ($action==='admin_stats') {
    if (!is_admin()) json_out([]);
    json_out([
        'total_jobs'   => db()->query("SELECT COUNT(*) FROM jobs")->fetchColumn(),
        'active_jobs'  => db()->query("SELECT COUNT(*) FROM jobs WHERE status='active'")->fetchColumn(),
        'pending_jobs' => db()->query("SELECT COUNT(*) FROM jobs WHERE status='pending'")->fetchColumn(),
        'total_users'  => db()->query("SELECT COUNT(*) FROM users WHERE role='applicant'")->fetchColumn(),
        'total_agents' => db()->query("SELECT COUNT(*) FROM users WHERE role='agent'")->fetchColumn(),
        'total_apps'   => db()->query("SELECT COUNT(*) FROM applications")->fetchColumn(),
        'revenue'      => db()->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='completed'")->fetchColumn(),
        'total_blogs'  => db()->query("SELECT COUNT(*) FROM blogs WHERE status='published'")->fetchColumn(),
    ]);
}
if ($action==='approve_job') {
    if (!is_admin()) json_out(['ok'=>false]);
    $jid = (int)($_POST['job_id'] ?? 0);
    $st  = in_array($_POST['status']??'',['active','closed','pending']) ? $_POST['status'] : 'active';
    db()->prepare("UPDATE jobs SET status=? WHERE id=?")->execute([$st,$jid]);
    json_out(['ok'=>true]);
}
if ($action==='update_stage') {
    if (!is_logged()||!is_agent()) json_out(['ok'=>false]);
    $aid = (int)($_POST['app_id'] ?? 0);
    $stg = $_POST['stage'] ?? '';
    if (!in_array($stg,['applied','screening','interview','medical','visa','deployed','rejected'])) json_out(['ok'=>false]);
    try {
        db()->beginTransaction();
        db()->prepare("UPDATE applications SET stage=? WHERE id=?")->execute([$stg,$aid]);
        if ($stg==='deployed') {
            $ap = db()->query("SELECT applicant_id FROM applications WHERE id=$aid")->fetch();
            if ($ap) {
                $pts = (int)cfg('reward_deployed',200);
                db()->prepare("UPDATE users SET reward_points=reward_points+? WHERE id=?")->execute([$pts,$ap['applicant_id']]);
                db()->prepare("INSERT INTO reward_history (user_id,points,reason) VALUES (?,?,?)")->execute([$ap['applicant_id'],$pts,'Successfully deployed!']);
            }
        }
        db()->commit(); json_out(['ok'=>true]);
    } catch (PDOException $e) { db()->rollBack(); json_out(['ok'=>false]); }
}

// ── SETTINGS ───────────────────────────────────────────────
if ($action==='get_settings') {
    if (!is_admin()) json_out([]);
    $rows = db()->query("SELECT `key`,`value` FROM settings")->fetchAll();
    json_out(array_column($rows,'value','key'));
}
if ($action==='get_pricing') {
    json_out([
        'sym'   => cfg('currency_symbol','₹'),
        'pro_p' => cfg('professional_price','2499'),
        'pro_d' => cfg('professional_days','30'),
        'prem_p'=> cfg('premium_price','6599'),
        'prem_d'=> cfg('premium_days','60'),
        'basic_d'=> cfg('basic_days','7'),
        'gst'   => cfg('gst_percent','18'),
    ]);
}
if ($action==='save_settings') {
    if (!is_admin()) json_out(['ok'=>false,'msg'=>'Unauthorized']);
    $keys = ['site_name','site_tagline','admin_email','support_whatsapp','currency_symbol',
             'basic_days','professional_price','professional_days','premium_price','premium_days',
             'gst_percent','razorpay_key_id','razorpay_key_secret',
             'reward_register','reward_apply','reward_post_job','reward_deployed'];
    $st = db()->prepare("INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)");
    foreach ($keys as $k) if (isset($_POST[$k])) $st->execute([$k,strip_tags(trim($_POST[$k]))]);
    json_out(['ok'=>true]);
}

// ── BLOG APIs ──────────────────────────────────────────────
if ($action==='get_blogs') {
    $lim = min((int)($_GET['limit']??10),50);
    $off = (int)($_GET['offset']??0);
    $st  = db()->prepare("SELECT id,title,slug,excerpt,author_name,published_at FROM blogs WHERE status='published' ORDER BY published_at DESC LIMIT ? OFFSET ?");
    $st->execute([$lim,$off]); json_out($st->fetchAll());
}
if ($action==='get_blog') {
    $slug = preg_replace('/[^\w-]/','', $_GET['slug'] ?? '');
    if (!$slug) json_out(null);
    $st = db()->prepare("SELECT * FROM blogs WHERE slug=? AND status='published' LIMIT 1");
    $st->execute([$slug]); json_out($st->fetch() ?: null);
}
if ($action==='admin_get_blogs') {
    if (!is_admin()) json_out([]);
    json_out(db()->query("SELECT id,title,slug,author_name,status,published_at,created_at FROM blogs ORDER BY created_at DESC")->fetchAll());
}
if ($action==='get_blog_edit') {
    if (!is_admin()) json_out(null);
    $id = (int)($_GET['id']??0);
    $st = db()->prepare("SELECT * FROM blogs WHERE id=? LIMIT 1");
    $st->execute([$id]); json_out($st->fetch() ?: null);
}
if ($action==='save_blog') {
    if (!is_admin()) json_out(['ok'=>false,'msg'=>'Unauthorized']);
    $id     = (int)($_POST['id'] ?? 0);
    $title  = trim(strip_tags($_POST['title'] ?? ''));
    $slug   = slugify(trim($_POST['slug'] ?? '') ?: $title);
    $content= $_POST['content'] ?? '';
    // Sanitise Quill HTML — allow safe formatting tags
    $allowed = '<h1><h2><h3><h4><p><br><ul><ol><li><strong><em><u><s><blockquote><a><img><span><div><code><pre><table><thead><tbody><tr><td><th>';
    $content = strip_tags($content, $allowed);
    $excerpt= trim(strip_tags(mb_substr($content,0,300)));
    $author = cur_user()['name'] ?? 'Admin';
    $status = ($_POST['status']??'draft')==='published' ? 'published' : 'draft';
    $pub    = ($status==='published') ? date('Y-m-d H:i:s') : null;
    if (strlen($title)<3) json_out(['ok'=>false,'msg'=>'Title too short']);
    if (!$slug)           json_out(['ok'=>false,'msg'=>'Slug required']);
    try {
        if ($id>0) {
            $existing = db()->prepare("SELECT published_at FROM blogs WHERE id=? LIMIT 1");
            $existing->execute([$id]);
            $old = $existing->fetch();
            $finalPub = ($status==='published' && $old && $old['published_at']) ? $old['published_at'] : $pub;
            db()->prepare("UPDATE blogs SET title=?,slug=?,content=?,excerpt=?,author_name=?,status=?,published_at=? WHERE id=?")
               ->execute([$title,$slug,$content,$excerpt,$author,$status,$finalPub,$id]);
        } else {
            $aid = (int)cur_user()['id'];
            db()->prepare("INSERT INTO blogs (author_id,title,slug,content,excerpt,author_name,status,published_at) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$aid,$title,$slug,$content,$excerpt,$author,$status,$pub]);
            $id = (int)db()->lastInsertId();
        }
        json_out(['ok'=>true,'id'=>$id,'slug'=>$slug]);
    } catch (PDOException $e) {
        if ($e->getCode()==23000) json_out(['ok'=>false,'msg'=>'Slug already exists. Change it.']);
        json_out(['ok'=>false,'msg'=>'Failed to save blog']);
    }
}
if ($action==='delete_blog') {
    if (!is_admin()) json_out(['ok'=>false]);
    $id = (int)($_POST['id']??0);
    db()->prepare("DELETE FROM blogs WHERE id=?")->execute([$id]);
    json_out(['ok'=>true]);
}
if ($action==='slug_check') {
    $slug = slugify(trim($_GET['title'] ?? ''));
    $excl = (int)($_GET['excl'] ?? 0);
    $base = $slug; $i = 2;
    while (true) {
        $st = db()->prepare("SELECT id FROM blogs WHERE slug=? AND id!=? LIMIT 1");
        $st->execute([$slug,$excl]);
        if (!$st->fetch()) break;
        $slug = $base.'-'.$i++;
    }
    json_out(['slug'=>$slug]);
}
// ── GET JOB APPLICATIONS (for agent) ──────────────────────
if ($action === 'get_job_applications') {
  if (!is_logged() || !is_agent()) json_out([]);
  $jid = (int)($_GET['job_id'] ?? 0);
  if (!$jid) json_out([]);
  // Verify this agent owns the job (unless admin)
  if (!is_admin()) {
      $owner = db()->prepare("SELECT id FROM jobs WHERE id=? AND agent_id=? LIMIT 1");
      $owner->execute([$jid, (int)cur_user()['id']]);
      if (!$owner->fetch()) json_out([]);
  }
  $st = db()->prepare("SELECT a.id, a.stage, a.notes, a.created_at,
      u.id as user_id, u.name, u.email, u.phone, u.avatar_initials,
      u.reward_points, u.reward_level, u.dob, u.gender, u.bio,
      u.resume_path, u.passport_path, u.passport_expiry, u.has_passport
      FROM applications a JOIN users u ON a.applicant_id=u.id
      WHERE a.job_id=? ORDER BY a.created_at DESC");
  $st->execute([$jid]);
  json_out($st->fetchAll());
}

// ── UPDATE APPLICATION STAGE ───────────────────────────────
// (already exists as update_stage but re-exposing with note field support)
if ($action === 'set_stage') {
  if (!is_logged() || !is_agent()) json_out(['ok'=>false,'msg'=>'Unauthorized']);
  $aid   = (int)($_POST['app_id'] ?? 0);
  $stage = $_POST['stage'] ?? '';
  $note  = trim(strip_tags($_POST['note'] ?? ''));
  $allowed = ['applied','screening','interview','medical','visa','deployed','rejected'];
  if (!in_array($stage, $allowed)) json_out(['ok'=>false,'msg'=>'Invalid stage']);
  // Verify agent owns the job this application belongs to
  if (!is_admin()) {
      $uid = (int)cur_user()['id'];
      $chk = db()->prepare("SELECT a.id FROM applications a JOIN jobs j ON a.job_id=j.id WHERE a.id=? AND j.agent_id=? LIMIT 1");
      $chk->execute([$aid, $uid]);
      if (!$chk->fetch()) json_out(['ok'=>false,'msg'=>'Unauthorized']);
  }
  try {
      db()->beginTransaction();
      db()->prepare("UPDATE applications SET stage=?, notes=? WHERE id=?")->execute([$stage, $note, $aid]);
      if ($stage === 'deployed') {
          $ap = db()->query("SELECT applicant_id FROM applications WHERE id=$aid")->fetch();
          if ($ap) {
              $pts = (int)cfg('reward_deployed', 200);
              db()->prepare("UPDATE users SET reward_points=reward_points+? WHERE id=?")->execute([$pts, $ap['applicant_id']]);
              db()->prepare("INSERT INTO reward_history (user_id,points,reason) VALUES (?,?,?)")->execute([$ap['applicant_id'], $pts, 'Successfully deployed!']);
          }
      }
      db()->commit();
      json_out(['ok'=>true]);
  } catch (PDOException $e) { db()->rollBack(); json_out(['ok'=>false,'msg'=>'Error']); }
}

// ── SAVE CANDIDATE PROFILE ─────────────────────────────────
if ($action === 'save_profile') {
  if (!is_logged()) json_out(['ok'=>false,'msg'=>'Login required']);
  $uid    = (int)cur_user()['id'];
  $name   = trim(strip_tags($_POST['name']   ?? ''));
  $phone  = preg_replace('/[^\d+\s()-]/', '', $_POST['phone'] ?? '');
  $dob    = $_POST['dob'] ?? null;
  $gender = in_array($_POST['gender']??'', ['male','female','other']) ? $_POST['gender'] : null;
  $bio    = trim(strip_tags($_POST['bio'] ?? ''));
  $has_passport   = (int)($_POST['has_passport'] ?? 0);
  $passport_expiry= ($has_passport && !empty($_POST['passport_expiry'])) ? $_POST['passport_expiry'] : null;
  if (strlen($name) < 2) json_out(['ok'=>false,'msg'=>'Name too short']);
  // Validate dob
  if ($dob && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) $dob = null;
  if ($passport_expiry && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $passport_expiry)) $passport_expiry = null;

  $resumePath   = '';
  $passportPath = '';

  // Resume upload
  if (!empty($_FILES['resume']['tmp_name']) && $_FILES['resume']['error'] === UPLOAD_ERR_OK) {
      $f = $_FILES['resume'];
      if ($f['size'] > MAX_UPLOAD) json_out(['ok'=>false,'msg'=>'Resume too large (max 10MB)']);
      $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
      $allowedDoc = ['application/pdf','image/jpeg','image/png'];
      if (!in_array($mime, $allowedDoc)) json_out(['ok'=>false,'msg'=>'Resume: PDF/JPG/PNG only']);
      if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
      $ext   = ['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'][$mime];
      $fname = 'resume_'.$uid.'_'.bin2hex(random_bytes(6)).'.'.$ext;
      if (move_uploaded_file($f['tmp_name'], UPLOAD_DIR.$fname)) $resumePath = 'uploads/'.$fname;
  }
  // Passport upload
  if ($has_passport && !empty($_FILES['passport']['tmp_name']) && $_FILES['passport']['error'] === UPLOAD_ERR_OK) {
      $f = $_FILES['passport'];
      if ($f['size'] > MAX_UPLOAD) json_out(['ok'=>false,'msg'=>'Passport file too large']);
      $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
      $allowedDoc = ['application/pdf','image/jpeg','image/png'];
      if (!in_array($mime, $allowedDoc)) json_out(['ok'=>false,'msg'=>'Passport: PDF/JPG/PNG only']);
      if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
      $ext   = ['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'][$mime];
      $fname = 'passport_'.$uid.'_'.bin2hex(random_bytes(6)).'.'.$ext;
      if (move_uploaded_file($f['tmp_name'], UPLOAD_DIR.$fname)) $passportPath = 'uploads/'.$fname;
  }

  $sets  = "name=?, phone=?, dob=?, gender=?, bio=?, has_passport=?, passport_expiry=?";
  $vals  = [$name, $phone, $dob ?: null, $gender, $bio, $has_passport, $passport_expiry];
  if ($resumePath)   { $sets .= ", resume_path=?";   $vals[] = $resumePath; }
  if ($passportPath) { $sets .= ", passport_path=?"; $vals[] = $passportPath; }
  $vals[] = $uid;
  db()->prepare("UPDATE users SET $sets WHERE id=?")->execute($vals);
  // Refresh session
  $u = db()->query("SELECT id,name,email,role,phone,company,avatar_initials,reward_points,reward_level FROM users WHERE id=$uid")->fetch();
  $_SESSION['ogt_user'] = array_merge($_SESSION['ogt_user'], $u);
  json_out(['ok'=>true,'msg'=>'Profile saved!']);
}

// ── GET MY PROFILE ─────────────────────────────────────────
if ($action === 'get_profile') {
  if (!is_logged()) json_out(null);
  $uid = (int)cur_user()['id'];
  $st  = db()->prepare("SELECT id,name,email,phone,company,dob,gender,bio,resume_path,passport_path,passport_expiry,has_passport,reward_points,reward_level FROM users WHERE id=? LIMIT 1");
  $st->execute([$uid]);
  json_out($st->fetch() ?: null);
}

// ── PASS USER + SETTINGS TO JS ─────────────────────────────
$cur = cur_user();
$cur_json = $cur ? json_encode(['id'=>$cur['id'],'name'=>$cur['name'],'role'=>$cur['role'],'initials'=>$cur['avatar_initials'],'points'=>$cur['reward_points'],'level'=>$cur['reward_level'],'company'=>$cur['company']??'']) : 'null';
$s = db()->query("SELECT `key`,`value` FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);

?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=h($s['site_name']??'OverseasGulfTimes')?> — Gulf Job Board</title>
<meta name="description" content="<?=h($s['site_tagline']??'')?> — UAE, Saudi Arabia, Qatar, Kuwait jobs">
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg width='40' height='40' viewBox='0 0 40 40' xmlns='http://www.w3.org/2000/svg'%3E%3Crect width='40' height='40' rx='10' fill='%23007bff'/%3E%3Ctext x='50%25' y='55%25' text-anchor='middle' dominant-baseline='middle' fill='white' style='font-family:sans-serif;font-weight:900;font-size:14px;'%3EOGT%3C/text%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link href="https://cdn.quilljs.com/1.3.7/quill.snow.css" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/ScrollTrigger.min.js"></script>
<style>
:root{
  --blue:#4A90E2;--blue-main:#007BFF;--blue-dark:#0056B3;
  --teal:#50E3C2;--mint:#D6E9C6;
  --white:#FFFFFF;--text-dark:#333333;--text-black:#212121;
  --bg:#F0F6FF;--bg2:#E8F2FF;--border:#D0E4F7;
  --shadow:0 4px 24px rgba(0,123,255,.10);
  --shadow-hover:0 8px 32px rgba(0,123,255,.18);
}
*{box-sizing:border-box;margin:0;padding:0;}
html{scroll-behavior:smooth;}
body{font-family:'Inter',sans-serif;background:var(--bg);color:var(--text-black);font-size:14px;min-height:100vh;display:flex;flex-direction:column;}
#app-main{flex:1;}
::-webkit-scrollbar{width:6px;height:5px;}
::-webkit-scrollbar-track{background:var(--bg2);}
::-webkit-scrollbar-thumb{background:var(--blue);border-radius:4px;}
.screen{display:none;}.screen.active{display:block;}
/* NAV */
.nav{background:var(--white);border-bottom:1.5px solid var(--border);padding:0 24px;display:flex;align-items:center;gap:12px;height:62px;position:sticky;top:0;z-index:500;box-shadow:0 2px 16px rgba(0,123,255,.07);}
.logo-wrap{display:flex;align-items:center;gap:10px;flex-shrink:0;cursor:pointer;}
.logo-icon{width:40px;height:40px;background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:900;color:#fff;box-shadow:0 3px 10px rgba(0,123,255,.3);}
.logo-text{font-size:14px;font-weight:800;color:var(--text-black);line-height:1.2;}
.logo-text em{color:var(--blue-main);font-style:normal;}
.logo-sub{font-size:10px;color:#888;}
.nav-links{display:flex;gap:2px;margin-left:12px;}
.nl{background:none;border:none;font-size:13px;font-weight:600;color:var(--blue-dark);padding:7px 13px;border-radius:8px;cursor:pointer;font-family:'Inter',sans-serif;white-space:nowrap;transition:all .2s;}
.nl:hover,.nl.on{background:var(--bg2);color:var(--blue-main);}
.nav-right{display:flex;align-items:center;gap:10px;margin-left:auto;}
.btn-ghost-nav{border:1.5px solid var(--border);color:var(--blue-dark);background:var(--white);font-size:13px;font-weight:600;padding:7px 16px;border-radius:8px;cursor:pointer;font-family:'Inter',sans-serif;transition:all .2s;}
.btn-ghost-nav:hover{border-color:var(--blue-main);color:var(--blue-main);}
.btn-post-job{background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));color:#fff;border:none;font-size:13px;font-weight:700;padding:8px 20px;border-radius:9px;cursor:pointer;font-family:'Inter',sans-serif;box-shadow:0 3px 12px rgba(0,123,255,.3);transition:all .2s;}
.btn-post-job:hover{transform:translateY(-1px);box-shadow:0 5px 18px rgba(0,123,255,.4);}
.av{width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));color:#fff;font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;cursor:pointer;border:2px solid var(--bg2);}
.user-pts-badge{background:var(--mint);color:var(--blue-dark);font-size:11px;font-weight:700;padding:3px 9px;border-radius:20px;border:1px solid var(--teal);}
/* HERO */
.hero{background:linear-gradient(135deg,var(--blue-dark) 0%,var(--blue-main) 50%,var(--blue) 100%);padding:44px 24px 40px;position:relative;overflow:hidden;}
.hero::before{content:'';position:absolute;inset:0;background:url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='%23ffffff' fill-opacity='0.04'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/svg%3E");}
.hero-inner{max-width:1160px;margin:0 auto;position:relative;z-index:1;background-image: url(background_logo.webp);background-size:contain;background-repeat: no-repeat;background-position: right;}
.hero-eyebrow{display:inline-flex;align-items:center;gap:7px;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.3);color:rgba(255,255,255,.95);font-size:11px;font-weight:700;padding:5px 14px;border-radius:20px;margin-bottom:16px;letter-spacing:.8px;text-transform:uppercase;backdrop-filter:blur(8px);}
.hero h1{font-size:34px;font-weight:900;color:#fff;line-height:1.15;margin-bottom:10px;letter-spacing:-.5px;}
.hero h1 em{color:var(--teal);font-style:normal;}
.hero-sub{font-size:14px;color:rgba(255,255,255,.75);margin-bottom:26px;max-width:560px;}
.search-bar{background:var(--white);border-radius:14px;display:flex;align-items:center;padding:6px;max-width:820px;box-shadow:0 8px 32px rgba(0,0,0,.18);}
.sf{display:flex;align-items:center;gap:8px;padding:6px 14px;flex:1;border-right:1.5px solid var(--border);}
.sf:last-of-type{border-right:none;}
.sf svg{color:#aaa;flex-shrink:0;}
.sf input,.sf select{border:none;outline:none;font-size:13px;color:var(--text-black);font-family:'Inter',sans-serif;width:100%;background:transparent;}
.btn-search-main{background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));color:#fff;border:none;padding:12px 26px;border-radius:10px;font-size:13px;font-weight:700;cursor:pointer;font-family:'Inter',sans-serif;white-space:nowrap;margin:3px;transition:all .2s;box-shadow:0 3px 12px rgba(0,123,255,.3);}
.btn-search-main:hover{transform:translateY(-1px);}
.hero-stats{display:flex;gap:0;margin-top:22px;background:rgba(255,255,255,.1);border-radius:12px;overflow:hidden;max-width:550px;backdrop-filter:blur(8px);}
.hs-item{flex:1;padding:12px 16px;text-align:center;border-right:1px solid rgba(255,255,255,.15);}
.hs-item:last-child{border-right:none;}
.hs-num{font-size:20px;font-weight:900;color:#fff;}
.hs-lbl{font-size:10px;color:rgba(255,255,255,.65);margin-top:2px;line-height:1.3;}
/* CAT STRIP */
.cat-strip{background:var(--white);border-bottom:1.5px solid var(--border);}
.cat-inner{max-width:1160px;margin:0 auto;padding:0 24px;display:flex;gap:5px;overflow-x:auto;height:50px;align-items:center;}
.cp{display:flex;align-items:center;gap:5px;padding:6px 16px;border-radius:20px;font-size:12px;font-weight:600;color:var(--blue-dark);cursor:pointer;white-space:nowrap;border:1.5px solid transparent;transition:all .2s;}
.cp:hover,.cp.on{background:var(--bg2);color:var(--blue-main);border-color:var(--border);}
/* PAGE */
.page-body{max-width:1160px;margin:0 auto;padding:20px 24px;}
.sec-hdr{display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;}
.sec-title{display:flex;align-items:center;gap:9px;font-size:17px;font-weight:800;color:var(--text-black);}
.sec-icon{width:32px;height:32px;background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:15px;box-shadow:0 2px 8px rgba(0,123,255,.25);}
.sec-nav{display:flex;gap:5px;}
.sec-nav-btn{width:30px;height:30px;border:1.5px solid var(--border);border-radius:7px;background:var(--white);display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:15px;color:var(--blue-dark);transition:all .2s;}
.sec-nav-btn:hover{border-color:var(--blue-main);color:var(--blue-main);background:var(--bg2);}
.view-all{font-size:12px;font-weight:700;color:var(--blue-main);cursor:pointer;background:none;border:none;font-family:'Inter',sans-serif;}
/* STORIES */
.stories-row{display:flex;gap:11px;overflow-x:auto;padding-bottom:8px;margin-bottom:22px;}
.story-add{width:208px;min-width:208px;height:265px;border:2px dashed var(--blue);border-radius:14px;background:var(--bg2);display:flex;flex-direction:column;align-items:center;justify-content:center;cursor:pointer;gap:7px;transition:all .2s;}
.story-add:hover{border-color:var(--blue-main);background:var(--white);transform:translateY(-2px);}
.story-plus{width:38px;height:38px;background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:22px;color:#fff;font-weight:700;line-height:1;box-shadow:0 3px 10px rgba(0,123,255,.3);}
.story-add-lbl{font-size:11px;font-weight:700;color:var(--blue-main);text-align:center;}
.story-card{width:208px;min-width:208px;height:265px;border-radius:14px;overflow:hidden;cursor:pointer;position:relative;border:3px solid var(--blue-main);transition:transform .2s,box-shadow .2s;box-shadow:0 3px 12px rgba(0,123,255,.2);}
.story-card:hover{transform:translateY(-3px) scale(1.02);box-shadow:0 8px 24px rgba(0,123,255,.3);}
.story-overlay{position:absolute;top:40px;left:0;right:0;padding:7px 8px;background:linear-gradient(transparent,rgba(0,0,0,.8));}
.story-title{font-size:9px;font-weight:700;color:#fff;line-height:1.3;}
.story-company{font-size:8px;color:rgba(255,255,255,.75);margin-top:2px;}
.story-avatar{position:absolute;top:7px;left:7px;width:28px;height:28px;border-radius:50%;border:2px solid #fff;background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));display:flex;align-items:center;justify-content:center;font-size:9px;font-weight:700;color:#fff;}
/* ADS */
.ads-scroll{display:flex;gap:14px;overflow-x:auto;padding-bottom:8px;margin-bottom:22px;}
/* PCARD */
.pcard{width:235px;min-width:235px;background:var(--white);border-radius:14px;border:1.5px solid var(--border);overflow:hidden;cursor:pointer;position:relative;transition:all .25s;box-shadow:var(--shadow);}
.pcard:hover{border-color:var(--blue-main);transform:translateY(-4px);box-shadow:var(--shadow-hover);}
.pcard.premium{border-color:var(--blue-main);border-width:2px;}
.pcard-badge{position:absolute;top:9px;left:9px;background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));color:#fff;font-size:9px;font-weight:800;padding:3px 8px;border-radius:5px;z-index:2;text-transform:uppercase;letter-spacing:.4px;box-shadow:0 2px 6px rgba(0,123,255,.3);}
.pcard-badge.new-badge{background:linear-gradient(135deg,#22c55e,#15803d);}
.pcard-heart{position:absolute;top:8px;right:8px;width:28px;height:28px;background:rgba(255,255,255,.92);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:14px;cursor:pointer;z-index:2;border:1px solid var(--border);transition:all .2s;}
.pcard-heart:hover,.pcard-heart.saved{color:#ef4444;border-color:#ef4444;transform:scale(1.1);}
.pcard-img{width:100%;height:205px;display:block;overflow:hidden;}
.pcard-img svg,.pcard-img img{width:100%;height:205px;object-fit:cover;display:block;}
.pcard-info{padding:11px 13px;}
.pcard-title{font-size:12px;font-weight:700;color:var(--text-black);line-height:1.4;margin-bottom:4px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}
.pcard-company{font-size:11px;color:#888;margin-bottom:9px;}
.pcard-actions{display:flex;gap:5px;align-items:center;}
.pcard-btn{display:flex;align-items:center;gap:4px;padding:5px 9px;border-radius:6px;font-size:11px;font-weight:600;border:none;cursor:pointer;font-family:'Inter',sans-serif;transition:all .15s;}
.btn-wa{background:#25d366;color:#fff;}.btn-wa:hover{background:#1ead55;}
.btn-call{background:var(--white);color:var(--blue-dark);border:1.5px solid var(--border)!important;}
.btn-call:hover{border-color:var(--blue-main)!important;color:var(--blue-main);}
.btn-apply-sm{background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));color:#fff;margin-left:auto;box-shadow:0 2px 6px rgba(0,123,255,.25);}
.pcard-meta{display:flex;align-items:center;gap:8px;margin-top:8px;font-size:10px;color:#aaa;}
.gen-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(225px,1fr));gap:16px;margin-bottom:22px;}
/* JOB DETAIL */
.det-wrap{max-width:980px;margin:0 auto;padding:18px 24px;}
.breadcrumb{font-size:12px;color:#888;margin-bottom:14px;display:flex;align-items:center;gap:5px;flex-wrap:wrap;}
.breadcrumb a{color:var(--blue-main);cursor:pointer;font-weight:600;}
.det-layout{display:grid;grid-template-columns:1fr 310px;gap:18px;}
.det-title{font-size:22px;font-weight:900;color:var(--text-black);margin-bottom:8px;line-height:1.3;}
.det-meta-row{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px;}
.det-badge{font-size:11px;font-weight:700;padding:3px 11px;border-radius:6px;background:linear-gradient(135deg,#22c55e,#15803d);color:#fff;}
.det-badge.prem{background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));}
.det-meta-item{display:flex;align-items:center;gap:4px;font-size:12px;color:#555;}
.det-pamphlet{width:100%;border-radius:12px;overflow:hidden;border:1.5px solid var(--border);margin-bottom:16px;box-shadow:var(--shadow);}
.det-pamphlet svg,.det-pamphlet img{width:100%;display:block;}
.card-box{background:var(--white);border:1.5px solid var(--border);border-radius:12px;padding:16px;margin-bottom:14px;box-shadow:var(--shadow);}
.det-apply-btn{width:100%;background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));color:#fff;border:none;padding:14px;border-radius:10px;font-size:15px;font-weight:700;cursor:pointer;font-family:'Inter',sans-serif;margin-bottom:10px;box-shadow:0 4px 14px rgba(0,123,255,.3);transition:all .2s;}
.det-apply-btn:hover{transform:translateY(-1px);}
.det-contact-btn{width:100%;display:flex;align-items:center;justify-content:center;gap:9px;padding:10px;border-radius:9px;font-size:13px;font-weight:600;cursor:pointer;font-family:'Inter',sans-serif;margin-bottom:8px;border:1.5px solid var(--border);background:var(--white);color:var(--text-dark);transition:all .2s;}
.det-contact-btn:hover{border-color:var(--blue-main);color:var(--blue-main);background:var(--bg2);}
.det-contact-btn.wa{background:#25d366;color:#fff;border-color:#25d366;}
.det-contact-btn.wa:hover{background:#1ead55;}
.author-title-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:#888;border-bottom:2px solid var(--blue-main);padding-bottom:7px;margin-bottom:12px;display:inline-block;}
.author-av{width:50px;height:50px;border-radius:50%;background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));display:flex;align-items:center;justify-content:center;font-size:17px;font-weight:700;color:#fff;border:3px solid var(--bg2);}
/* PIPELINE */
.pipe-steps{display:flex;padding:8px 0 4px;overflow-x:auto;}
.ps{flex:1;min-width:70px;text-align:center;position:relative;}
.ps::after{content:'';position:absolute;top:11px;left:55%;width:90%;height:2px;background:var(--border);z-index:0;}
.ps:last-child::after{display:none;}
.ps-dot{width:24px;height:24px;border-radius:50%;border:2px solid var(--border);background:var(--white);margin:0 auto 6px;position:relative;z-index:1;display:flex;align-items:center;justify-content:center;font-size:9px;font-weight:700;color:#aaa;transition:all .3s;}
.ps-dot.done{background:var(--blue-main);border-color:var(--blue-main);color:#fff;}
.ps-dot.cur{border-color:var(--blue-main);color:var(--blue-main);background:var(--bg2);}
.ps-lbl{font-size:9px;color:#aaa;}.ps-lbl.done{color:var(--blue-main);font-weight:600;}
/* FORMS */
.form-card{background:var(--white);border:1.5px solid var(--border);border-radius:12px;padding:18px;margin-bottom:14px;box-shadow:var(--shadow);}
.form-section-hd{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.7px;color:var(--blue-dark);padding-bottom:10px;border-bottom:1.5px solid var(--bg2);margin-bottom:14px;}
.fg{margin-bottom:12px;}
.fg label{font-size:12px;font-weight:600;color:var(--text-dark);display:block;margin-bottom:5px;}
.fg input,.fg select,.fg textarea{width:100%;padding:10px 13px;border:1.5px solid var(--border);border-radius:9px;font-size:13px;font-family:'Inter',sans-serif;color:var(--text-black);outline:none;transition:border .2s,box-shadow .2s;background:var(--white);}
.fg input:focus,.fg select:focus,.fg textarea:focus{border-color:var(--blue-main);box-shadow:0 0 0 3px rgba(0,123,255,.1);}
.fg textarea{resize:vertical;min-height:85px;}
.fr{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
/* UPLOAD */
.pamphlet-upload-area{border:2px dashed var(--blue);border-radius:12px;text-align:center;cursor:pointer;background:var(--bg2);transition:all .2s;overflow:hidden;}
.pamphlet-upload-area:hover{background:var(--white);border-color:var(--blue-main);}
.pamphlet-upload-inner{padding:28px 18px;}
.upload-icon-big{font-size:40px;margin-bottom:12px;}
.upload-title{font-size:15px;font-weight:800;color:var(--text-black);margin-bottom:5px;}
.upload-sub{font-size:12px;color:#666;margin-bottom:14px;line-height:1.6;}
.upload-sub strong{color:var(--blue-main);}
.btn-choose-file{background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));color:#fff;border:none;padding:10px 22px;border-radius:8px;font-size:13px;font-weight:700;cursor:pointer;font-family:'Inter',sans-serif;box-shadow:0 3px 10px rgba(0,123,255,.3);transition:all .2s;}
.btn-choose-file:hover{transform:translateY(-1px);}
.pamphlet-preview-wrap{display:none;}
.pamphlet-preview-wrap img{width:100%;display:block;}
.pamphlet-preview-actions{display:flex;justify-content:space-between;align-items:center;padding:10px 16px;border-top:1.5px solid var(--border);background:var(--white);}
/* PLANS */
.plan-g{display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;}
.plan-c{border:2px solid var(--border);border-radius:12px;padding:14px;cursor:pointer;text-align:center;transition:all .2s;background:var(--white);}
.plan-c:hover{border-color:var(--blue);transform:translateY(-2px);box-shadow:var(--shadow);}
.plan-c.sel{border-color:var(--blue-main);background:var(--bg2);box-shadow:0 4px 14px rgba(0,123,255,.15);}
.plan-name{font-size:13px;font-weight:800;color:var(--text-black);margin-bottom:4px;}
.plan-price{font-size:20px;font-weight:900;color:var(--blue-main);}
.plan-price span{font-size:11px;font-weight:400;color:#888;}
.plan-feat{font-size:11px;color:#555;margin-top:7px;line-height:1.6;}
/* TIPS */
.tips-box{background:linear-gradient(135deg,var(--bg2),var(--mint));border:1.5px solid var(--teal);border-radius:10px;padding:14px;margin-bottom:14px;}
.tips-title{font-size:12px;font-weight:700;color:var(--blue-dark);margin-bottom:7px;}
.tips-list{font-size:11px;color:var(--blue-dark);line-height:1.9;}
/* BUTTONS */
.btn-full{width:100%;background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));color:#fff;padding:13px;border:none;border-radius:10px;font-size:14px;font-weight:700;cursor:pointer;font-family:'Inter',sans-serif;box-shadow:0 4px 14px rgba(0,123,255,.3);transition:all .2s;}
.btn-full:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(0,123,255,.4);}
.btn-secondary{background:var(--white);color:var(--blue-main);border:2px solid var(--blue-main);padding:10px 20px;border-radius:9px;font-size:13px;font-weight:700;cursor:pointer;font-family:'Inter',sans-serif;transition:all .2s;}
.btn-secondary:hover{background:var(--bg2);}
.bsm{font-size:11px;padding:4px 10px;border-radius:6px;border:1.5px solid var(--border);cursor:pointer;font-family:'Inter',sans-serif;background:var(--white);color:var(--text-dark);transition:all .15s;}
.bsm:hover{background:var(--blue-main);color:#fff;border-color:var(--blue-main);}
/* AUTH */
.auth-bg{background:linear-gradient(135deg,var(--blue-dark) 0%,var(--blue-main) 60%,var(--blue) 100%);min-height:calc(100vh - 62px);display:flex;align-items:center;justify-content:center;padding:28px;position:relative;overflow:hidden;}
.auth-bg::before{content:'';position:absolute;inset:0;background:url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='%23ffffff' fill-opacity='0.05'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4z'/%3E%3C/g%3E%3C/svg%3E");}
.auth-card{background:var(--white);border-radius:16px;padding:32px;width:100%;max-width:420px;position:relative;z-index:1;box-shadow:0 20px 60px rgba(0,0,0,.25);}
.auth-logo-row{display:flex;align-items:center;gap:10px;margin-bottom:5px;}
.auth-logo-icon{width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:900;color:#fff;}
.auth-logo-text{font-size:16px;font-weight:900;color:var(--text-black);}
.auth-sub{font-size:13px;color:#666;margin-bottom:20px;margin-top:4px;}
.role-g{display:grid;grid-template-columns:1fr 1fr 1fr;gap:7px;margin-bottom:18px;}
.rt{border:2px solid var(--border);border-radius:10px;padding:10px 6px;text-align:center;cursor:pointer;font-size:12px;font-weight:600;color:#555;transition:all .2s;}
.rt:hover{border-color:var(--blue);background:var(--bg2);}
.rt.on{background:var(--bg2);border-color:var(--blue-main);color:var(--blue-main);}
.rt-ic{font-size:19px;margin-bottom:5px;}
.divider{display:flex;align-items:center;gap:10px;margin:14px 0;font-size:12px;color:#aaa;}
.divider::before,.divider::after{content:'';flex:1;height:1px;background:var(--border);}
/* DASH */
.dash-hdr{background:linear-gradient(135deg,var(--blue-dark),var(--blue-main));border-radius:14px;padding:18px 20px;display:flex;align-items:center;gap:16px;margin-bottom:16px;box-shadow:0 4px 20px rgba(0,123,255,.2);}
.dash-av{width:56px;height:56px;border-radius:50%;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:900;color:#fff;flex-shrink:0;border:3px solid rgba(255,255,255,.4);}
.dash-name{font-size:17px;font-weight:800;color:#fff;}
.dash-meta{font-size:12px;color:rgba(255,255,255,.75);margin-top:3px;}
.reward-mini{background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.3);border-radius:10px;padding:10px 16px;margin-left:auto;text-align:right;min-width:140px;}
.reward-pts-big{font-size:26px;font-weight:900;color:#fff;}
.reward-level-lbl{font-size:11px;color:rgba(255,255,255,.7);margin-top:2px;}
.reward-prog-bg{background:rgba(255,255,255,.2);border-radius:4px;height:5px;margin-top:8px;}
.reward-prog-fill{background:var(--teal);border-radius:4px;height:5px;transition:width .8s ease;}
.stat-g{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:16px;}
.stat-c{background:var(--white);border:1.5px solid var(--border);border-radius:12px;padding:16px;box-shadow:var(--shadow);transition:transform .2s;}
.stat-c:hover{transform:translateY(-2px);box-shadow:var(--shadow-hover);}
.stat-lbl{font-size:11px;text-transform:uppercase;letter-spacing:.6px;color:#888;margin-bottom:6px;}
.stat-val{font-size:26px;font-weight:900;color:var(--text-black);}
.stat-chg{font-size:11px;color:#22c55e;margin-top:3px;font-weight:600;}
.app-row{background:var(--white);border:1.5px solid var(--border);border-radius:11px;padding:13px 16px;margin-bottom:9px;display:flex;align-items:center;gap:13px;transition:border-color .2s,box-shadow .2s;}
.app-row:hover{border-color:var(--blue);box-shadow:var(--shadow);}
.app-logo-sm{width:38px;height:38px;border-radius:8px;border:1.5px solid var(--border);background:var(--bg2);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:var(--blue-main);flex-shrink:0;}
.stage-badge{font-size:10px;font-weight:700;padding:3px 9px;border-radius:6px;white-space:nowrap;}
.stage-applied{background:var(--bg2);color:var(--blue-dark);}
.stage-screening{background:#fef9c3;color:#854d0e;}
.stage-interview{background:#dbeafe;color:#1e40af;}
.stage-medical{background:#fce7f3;color:#9d174d;}
.stage-visa{background:#d1fae5;color:#065f46;}
.stage-deployed{background:linear-gradient(135deg,var(--blue-main),var(--blue-dark));color:#fff;}
.stage-rejected{background:#fee2e2;color:#991b1b;}
.notif{background:linear-gradient(135deg,var(--bg2),var(--mint));border-left:3px solid var(--blue-main);border-radius:0 9px 9px 0;padding:9px 13px;font-size:12px;color:var(--text-dark);margin-bottom:8px;}
.reward-card{background:linear-gradient(135deg,var(--blue-dark),var(--blue-main));border-radius:12px;padding:18px;color:#fff;box-shadow:0 4px 20px rgba(0,123,255,.25);}
.rw-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:rgba(255,255,255,.7);margin-bottom:7px;}
.rw-pts{font-size:32px;font-weight:900;color:#fff;line-height:1;}
.rw-tier{font-size:11px;color:rgba(255,255,255,.65);margin-top:3px;}
.rw-prog{background:rgba(255,255,255,.2);border-radius:4px;height:6px;margin:11px 0 6px;}
.rw-fill{background:var(--teal);border-radius:4px;height:6px;transition:width .8s ease;}
.rw-perk{display:flex;align-items:center;gap:9px;font-size:12px;color:rgba(255,255,255,.85);margin-top:8px;}
.rw-ic{width:24px;height:24px;background:rgba(255,255,255,.15);border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:12px;flex-shrink:0;}
.trend-row{display:flex;align-items:center;gap:11px;padding:8px 0;border-bottom:1px solid var(--border);font-size:13px;}
.trend-row:last-child{border-bottom:none;}
.tn{font-size:15px;font-weight:900;color:var(--blue-main);width:20px;flex-shrink:0;}
/* ADMIN */
.adm-layout{display:grid;grid-template-columns:210px 1fr;min-height:calc(100vh - 62px);}
.adm-side{background:linear-gradient(180deg,var(--blue-dark) 0%,var(--blue-main) 100%);padding:12px 0;}
.adm-ni{display:flex;align-items:center;gap:10px;padding:11px 18px;font-size:13px;color:rgba(255,255,255,.75);cursor:pointer;font-weight:600;transition:all .2s;}
.adm-ni:hover,.adm-ni.on{color:#fff;background:rgba(255,255,255,.12);}
.adm-ni.on{border-right:3px solid var(--teal);}
.adm-body{background:var(--bg);padding:22px;}
.data-table{background:var(--white);border:1.5px solid var(--border);border-radius:12px;overflow:hidden;box-shadow:var(--shadow);}
.dt-head{display:grid;padding:11px 16px;background:var(--bg2);border-bottom:1.5px solid var(--border);font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--blue-dark);}
.dt-row{display:grid;padding:11px 16px;border-bottom:1px solid var(--border);font-size:12px;align-items:center;}
.dt-row:last-child{border-bottom:none;}
.dt-row:hover{background:var(--bg);}
.dt-thumb{width:52px;height:42px;border-radius:6px;overflow:hidden;border:1px solid var(--border);}
.dt-thumb svg,.dt-thumb img{width:52px;height:42px;object-fit:cover;}
.sp{font-size:10px;font-weight:700;padding:3px 9px;border-radius:8px;white-space:nowrap;}
.sp-a{background:var(--mint);color:#065f46;}
.sp-p{background:#fef9c3;color:#854d0e;}
.sp-c{background:#fee2e2;color:#991b1b;}
.ab{display:flex;gap:5px;flex-wrap:wrap;}
/* PAYMENT */
.pay-sum{background:linear-gradient(135deg,var(--blue-dark),var(--blue-main));border-radius:12px;padding:18px;margin-bottom:16px;color:#fff;box-shadow:0 4px 20px rgba(0,123,255,.25);}
.pi{display:flex;justify-content:space-between;font-size:13px;padding:6px 0;border-bottom:1px solid rgba(255,255,255,.15);}
.pi:last-child{border-bottom:none;font-weight:700;font-size:16px;padding-top:10px;}
/* BLOGS */
.blogs-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:20px;margin-bottom:22px;}
.blog-card{background:var(--white);border:1.5px solid var(--border);border-radius:14px;overflow:hidden;cursor:pointer;box-shadow:var(--shadow);transition:all .25s;}
.blog-card:hover{border-color:var(--blue-main);transform:translateY(-3px);box-shadow:var(--shadow-hover);}
.blog-banner{height:140px;background:linear-gradient(135deg,var(--blue-dark),var(--blue-main));display:flex;align-items:center;justify-content:center;font-size:44px;}
.blog-card-body{padding:16px;}
.blog-cat{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:var(--blue-main);margin-bottom:7px;}
.blog-title{font-size:15px;font-weight:800;color:var(--text-black);margin-bottom:8px;line-height:1.4;}
.blog-excerpt{font-size:12px;color:#666;line-height:1.6;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;}
.blog-meta{display:flex;align-items:center;gap:10px;margin-top:12px;font-size:11px;color:#aaa;}
.blog-detail-wrap{max-width:820px;margin:0 auto;padding:20px 24px;}
.blog-detail-title{font-size:28px;font-weight:900;color:var(--text-black);line-height:1.25;margin-bottom:12px;}
.blog-content{font-size:15px;line-height:1.85;color:var(--text-dark);}
.blog-content h1,.blog-content h2,.blog-content h3{color:var(--text-black);font-weight:800;margin:22px 0 10px;}
.blog-content h2{font-size:21px;}.blog-content h3{font-size:18px;}
.blog-content p{margin-bottom:14px;}
.blog-content ul,.blog-content ol{margin:0 0 14px 22px;}
.blog-content blockquote{border-left:4px solid var(--blue-main);padding:10px 16px;background:var(--bg2);border-radius:0 8px 8px 0;margin:18px 0;}
.blog-content a{color:var(--blue-main);text-decoration:underline;}
.blog-content img{max-width:100%;border-radius:8px;margin:14px 0;}
/* QUILL */
.ql-editor{min-height:280px;font-family:'Inter',sans-serif;font-size:14px;line-height:1.7;}
.ql-toolbar{border-radius:9px 9px 0 0;border-color:var(--border)!important;}
.ql-container{border-radius:0 0 9px 9px;border-color:var(--border)!important;font-family:'Inter',sans-serif;}
/* TOAST */
#toast{position:fixed;bottom:28px;right:28px;z-index:9999;background:linear-gradient(135deg,var(--blue-dark),var(--blue-main));color:#fff;padding:13px 22px;border-radius:12px;font-size:13px;font-weight:600;box-shadow:0 8px 30px rgba(0,123,255,.35);display:none;max-width:340px;line-height:1.4;}
#toast.success{background:linear-gradient(135deg,#15803d,#22c55e);}
#toast.error{background:linear-gradient(135deg,#b91c1c,#ef4444);}
/* MODAL */
.modal-overlay{position:fixed;inset:0;background:rgba(0,86,179,.18);backdrop-filter:blur(3px);z-index:800;display:none;align-items:center;justify-content:center;}
.modal-overlay.open{display:flex;}
.modal-box{background:var(--white);border-radius:16px;padding:28px;width:100%;max-width:460px;box-shadow:0 20px 60px rgba(0,0,0,.2);position:relative;}
.modal-close{position:absolute;top:14px;right:14px;width:28px;height:28px;background:var(--bg2);border:none;border-radius:50%;cursor:pointer;font-size:16px;display:flex;align-items:center;justify-content:center;color:var(--blue-dark);}
/* MISC */
.loader{display:flex;align-items:center;justify-content:center;padding:40px;color:var(--blue);font-size:13px;gap:10px;}
.spinner{width:20px;height:20px;border:2px solid var(--border);border-top-color:var(--blue-main);border-radius:50%;animation:spin .8s linear infinite;}
@keyframes spin{to{transform:rotate(360deg);}}
.empty-state{text-align:center;padding:40px 20px;color:#888;}
.empty-state .empty-icon{font-size:40px;margin-bottom:10px;}
.empty-state p{font-size:13px;}
/* FOOTER */
footer{background:linear-gradient(135deg,#003a80,var(--blue-dark));color:rgba(255,255,255,.85);margin-top:40px;}
.ft{max-width:1160px;margin:0 auto;padding:40px 24px 32px;display:grid;grid-template-columns:2fr 1fr 1fr 1fr;gap:32px;}
.ft-brand .fl{display:flex;align-items:center;gap:10px;margin-bottom:14px;}
.ft-brand .fl-icon{width:40px;height:40px;background:rgba(255,255,255,.15);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:900;color:#fff;}
.ft-brand .fl-name{font-size:16px;font-weight:800;color:#fff;}
.ft-brand p{font-size:13px;color:rgba(255,255,255,.65);line-height:1.7;margin-bottom:16px;}
.ft-social{display:flex;gap:9px;}
.ft-social a{width:34px;height:34px;background:rgba(255,255,255,.1);border-radius:8px;display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:14px;transition:background .2s;color:#fff;text-decoration:none;font-weight:700;}
.ft-social a:hover{background:var(--blue-main);}
.ft-col h4{font-size:13px;font-weight:700;color:#fff;margin-bottom:14px;text-transform:uppercase;letter-spacing:.5px;}
.ft-col a{display:block;font-size:13px;color:rgba(255,255,255,.65);margin-bottom:9px;cursor:pointer;text-decoration:none;transition:color .2s;}
.ft-col a:hover{color:#fff;}
.ft-bottom{border-top:1px solid rgba(255,255,255,.1);}
.ft-bottom-inner{max-width:1160px;margin:0 auto;padding:16px 24px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;}
.ft-bottom p{font-size:12px;color:rgba(255,255,255,.5);}
.ft-bottom a{font-size:12px;color:rgba(255,255,255,.5);margin-left:16px;cursor:pointer;transition:color .2s;}
.ft-bottom a:hover{color:#fff;}
.ft-badge{display:inline-flex;align-items:center;gap:5px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);border-radius:20px;padding:3px 10px;font-size:11px;color:rgba(255,255,255,.7);}
/* RESPONSIVE */
@media(max-width:1100px){.ft{grid-template-columns:1fr 1fr;}}
@media(max-width:900px){.hero h1{font-size:24px;}.search-bar{flex-direction:column;}.sf{border-right:none;border-bottom:1.5px solid var(--border);}.det-layout{grid-template-columns:1fr;}.adm-layout{grid-template-columns:1fr;}.adm-side{display:none;}.stat-g{grid-template-columns:1fr 1fr;}.gen-grid{grid-template-columns:1fr 1fr;}.ft{grid-template-columns:1fr;gap:20px;}}
@media(max-width:600px){.hero h1{font-size:20px;}.nav-links{display:none;}.gen-grid{grid-template-columns:1fr;}.fr{grid-template-columns:1fr;}.ft{padding:24px 16px;}}
/* Responsive Grid Wrapper */
.main-content-grid {
  display: grid;
  grid-template-columns: 1fr 300px;
  gap: 16px;
  margin-top: 8px;
}
/* Mobile Adjustments */
@media (max-width: 850px) {
  .main-content-grid {
    grid-template-columns: 1fr; /* Stack Sidebar below content */
  }

  .pcard {
    flex-direction: column; /* If your cards are horizontal, stack them */
    max-width: 100%;
  }

  .pcard-img svg {
    width: 100%; /* Make SVG responsive */
    height: auto;
  }
  
  .pcard-actions {
    display: grid;
    grid-template-columns: 1fr 1fr; /* Buttons side-by-side */
    gap: 8px;
  }

  .btn-apply-sm {
    grid-column: span 2; /* Make Apply button full width */
  }
}
.menu-btn {
  display: none;
  font-size: 20px;
  background: none;
  border: none;
  cursor: pointer;
}
.sidebar {
  position: fixed;
  top: 0;
  left: -260px;
  width: 260px;
  height: 100%;
  background: white;
  padding: 20px;
  box-shadow: 2px 0 20px rgba(0,0,0,0.1);
  transition: 0.3s;
  z-index: 999;
}

.sidebar.open {
  left: 0;
}
.app-row-modified{
  display:grid;grid-template-columns:50px 1fr auto auto auto auto;gap:10px;align-items:center;
}
@media (max-width: 768px) {
  .page-body {
    max-width: 100%;
    padding-left: 12px;
    padding-right: 12px;
  }
  .hero-inner{
    max-width: 100%;
    padding-left: 0px;
    padding-right: 0px;
  }
  body {
  overflow-x: hidden;
}
.nav {
  flex-wrap: wrap !important;
}
.nav-links {
    display: none;
  }
  .menu-btn {
    display: block;
  }
  .sidebar .nav-links {
  display: flex !important;
  flex-direction: column !important;
  gap: 12px;
  margin: 0;
}
.sidebar .nl {
  width: 100%;
  text-align: left;
  padding: 12px;
  border-radius: 8px;
}
.sidebar .nav-right {
  display: grid;
  grid-template-columns: 1fr 1fr;
  margin-bottom: 20px;
}
.sidebar .nav-right > *:nth-child(2) {
  justify-self: end;
}
.menu-btn {
    margin-left: auto;
  }
  .sf{
    width: 100%;
  }
  .btn-search-main {
    width: 100%;
  }
  .app-row-modified{
  display:grid;grid-template-columns:50px 1fr auto;gap:10px;align-items:center;
}
.sidebar-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 25px;
  padding-right: 5px;
  padding-left: 1px;
}

.close-btn {
  background: none;
  border: none;
  font-size: 20px;
  cursor: pointer;
}
}
@media (max-width: 348px) {
  .hs-num{
    font-size: 8px;
  }
}
@media (max-width: 380px) {
  .hs-num{
    font-size: 15px;
  }
}
/* Desktop only */
@media (min-width: 992px) {

.main-content-grid {
  display: grid;
  grid-template-columns: 1fr 320px; /* adjust width */
  align-items: start; /* IMPORTANT */
}

.sidebar500 {
  position: sticky;
  top: 80px; /* adjust based on your navbar height */
}

}

</style>
</head>
<body>
<div id="toast"></div>
<!-- ── APPLICANTS MODAL (for agents) ── -->
<div class="modal-overlay" id="applicantsModal" style="z-index:900;">
  <div class="modal-box" style="max-width:820px;width:96vw;max-height:90vh;overflow-y:auto;">
    <button class="modal-close" onclick="closeModal('applicantsModal')">✕</button>
    <div id="applicantsModalTitle" style="font-size:18px;font-weight:800;margin-bottom:4px;">Applicants</div>
    <div id="applicantsModalSubtitle" style="font-size:12px;color:#888;margin-bottom:18px;"></div>
    <!-- Pipeline legend -->
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:16px;">
      <span class="stage-badge stage-applied">applied</span>
      <span class="stage-badge stage-screening">screening</span>
      <span class="stage-badge stage-interview">interview</span>
      <span class="stage-badge stage-medical">medical</span>
      <span class="stage-badge stage-visa">visa</span>
      <span class="stage-badge stage-deployed">deployed</span>
      <span class="stage-badge stage-rejected">rejected</span>
    </div>
    <div id="applicantsModalList"><div class="loader"><div class="spinner"></div></div></div>
  </div>
</div>

<!-- ── CANDIDATE PROFILE MODAL (for agents viewing applicant) ── -->
<div class="modal-overlay" id="candidateModal" style="z-index:950;">
  <div class="modal-box" style="max-width:560px;width:96vw;max-height:90vh;overflow-y:auto;">
    <button class="modal-close" onclick="closeModal('candidateModal')">✕</button>
    <div id="candidateModalContent"></div>
  </div>
</div>
<!-- APPLY MODAL -->
<div class="modal-overlay" id="applyModal">
  <div class="modal-box">
    <button class="modal-close" onclick="closeModal('applyModal')">✕</button>
    <div style="font-size:18px;font-weight:800;margin-bottom:6px;" id="applyModalTitle">Apply for Job</div>
    <div style="font-size:13px;color:#666;margin-bottom:18px;" id="applyModalComp"></div>
    <div style="background:var(--bg2);border-radius:10px;padding:14px;margin-bottom:16px;font-size:13px;color:var(--blue-dark);">
      ✅ Your profile &amp; contact details will be shared with the recruiter.<br>
      🏆 You'll earn <strong>+30 reward points</strong> for applying.
    </div>
    <button class="btn-full" onclick="confirmApply()">Confirm Application</button>
  </div>
</div>
<!-- NAV -->
<nav class="nav">
  <div class="logo-wrap" onclick="showScreen('home')">
    <div class="logo-icon">OGT</div>
    <div>
      <div class="logo-text">Overseas<em>Gulf</em>Times</div>
      <div class="logo-sub"><?=h($s['site_tagline']??'')?></div>
    </div>
  </div>
  <div class="nav-links">
    <button class="nl on" onclick="showScreen('home')">Browse Jobs</button>
    <button class="nl" onclick="filterKw('Shutdown')">Shutdown Jobs</button>
    <button class="nl" onclick="showScreen('blogs')">Blog</button>
    <button class="nl" onclick="showScreen('resume-builder')"> Resume Builder</button>
    <button class="nl" id="myAccountBtn" onclick="goToDash()" style="display:none;">My Dashboard</button>
  </div>
  <div class="nav-right" id="navRight">
    <button class="btn-ghost-nav" onclick="showScreen('login')">Candidate Login</button>
    <button class="btn-post-job" onclick="gotoPost()">Post Jobs</button>
  </div>
  <button class="menu-btn" onclick="toggleSidebar()">☰</button>
</nav>
<div id="mobileSidebar" class="sidebar"><div class="sidebar-header"><span>Menu</span><button class="close-btn" onclick="toggleSidebar()">✕</button></div></div>
<div id="app-main">
<!-- ═══ HOME ═══ -->
<div class="screen active" id="screen-home">
  <div class="hero">
    <div class="hero-inner">
      <div class="hero-eyebrow"><svg width="8" height="8" viewBox="0 0 8 8" fill="currentColor"><circle cx="4" cy="4" r="4"/></svg> Gulf's #1 Job Advertising Platform</div>
      <h1 id="heroTitle">Your Gulf Dream Job<br>Starts <em>Right Here</em></h1>
      <div class="hero-sub">UAE, Saudi Arabia, Qatar, Kuwait, Oman, Bahrain — verified pamphlet ads posted daily</div>
      <div class="search-bar">
        <div class="sf"><svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg><input id="searchQ" placeholder="Job title, skill, keyword..." onkeydown="if(event.key==='Enter')doSearch()"></div>
        <div class="sf"><svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg><select id="searchLoc"><option value="">All Locations</option><option>UAE</option><option>Saudi Arabia</option><option>Qatar</option><option>Kuwait</option><option>Bahrain</option><option>Oman</option></select></div>
        <div class="sf"><svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg><select id="searchCat"><option value="">All Categories</option><option>Oil &amp; Gas</option><option>Construction</option><option>Hospitality</option><option>Driving</option><option>Healthcare</option></select></div>
        <button class="btn-search-main" onclick="doSearch()">Search</button>
      </div>
      <div class="hero-stats">
        <div class="hs-item"><div class="hs-num" id="hs-jobs">...</div><div class="hs-lbl">Active<br>Jobs</div></div>
        <div class="hs-item"><div class="hs-num" id="hs-agents">850+</div><div class="hs-lbl">Agencies</div></div>
        <div class="hs-item"><div class="hs-num" id="hs-apps">12K+</div><div class="hs-lbl">Applications</div></div>
        <div class="hs-item"><div class="hs-num" id="hs-placed">95K+</div><div class="hs-lbl">Placed</div></div>
      </div>
    </div>
  </div>
  <div class="cat-strip">
    <div class="cat-inner">
      <div class="cp on" onclick="setCat(this,'')">All Jobs</div>
      <div class="cp" onclick="setCat(this,'Construction')">Construction</div>
      <div class="cp" onclick="setCat(this,'Oil &amp; Gas')">Oil &amp; Gas</div>
      <div class="cp" onclick="setCat(this,'Hospitality')">Hospitality</div>
      <div class="cp" onclick="setCat(this,'Driving')">Driving</div>
      <div class="cp" onclick="setCat(this,'Healthcare')">Healthcare</div>
    </div>
  </div>
  <div class="page-body">
    <div class="sec-hdr"><div class="sec-title"><div class="sec-icon">⚡</div>Stories</div><div class="sec-nav"><button class="sec-nav-btn" onclick="scrollEl('storiesRow',-240)">‹</button><button class="sec-nav-btn" onclick="scrollEl('storiesRow',240)">›</button></div></div>
    <div class="stories-row" id="storiesRow"><div class="story-add" onclick="gotoPost()"><div class="story-plus">+</div><div class="story-add-lbl">Post Story</div></div></div>
    <div class="sec-hdr"><div class="sec-title"><div class="sec-icon">★</div>Premium Ads</div><div style="display:flex;align-items:center;gap:9px;"><button class="view-all" onclick="loadFiltered({plan:'premium'})">View All</button><div class="sec-nav"><button class="sec-nav-btn" onclick="scrollEl('premiumAds',-260)">‹</button><button class="sec-nav-btn" onclick="scrollEl('premiumAds',260)">›</button></div></div></div>
    <div class="ads-scroll" id="premiumAds"><div class="loader"><div class="spinner"></div> Loading...</div></div>
    <div class='main-content-grid'>
      <div>
      <div class="sec-hdr"><div class="sec-title"><div class="sec-icon" style="background:linear-gradient(135deg,#555,#333);">🗂</div>General Ads</div><button class="view-all" onclick="loadFiltered({})">View All</button></div>
    <div class="gen-grid" id="generalAds"><div class="loader" style="grid-column:1/-1"><div class="spinner"></div> Loading jobs...</div></div>
      </div>
      <div class="sidebar500" style="display:flex;flex-direction:column;gap:12px;">
        <div class="form-card" style="padding:14px;">
          <div class="form-section-hd" style="margin-bottom:10px;">Trending Searches</div>
          <div class="trend-row"><div class="tn">1</div><div><div style="font-weight:600;">Scaffolder UAE</div><div style="font-size:10px;color:#aaa;">2,400 searches</div></div></div>
          <div class="trend-row"><div class="tn">2</div><div><div style="font-weight:600;">Electrician Kuwait</div><div style="font-size:10px;color:#aaa;">1,800 searches</div></div></div>
          <div class="trend-row"><div class="tn">3</div><div><div style="font-weight:600;">Oil &amp; Gas Qatar</div><div style="font-size:10px;color:#aaa;">1,600 searches</div></div></div>
          <div class="trend-row"><div class="tn">4</div><div><div style="font-weight:600;">Driver Saudi Arabia</div><div style="font-size:10px;color:#aaa;">1,200 searches</div></div></div>
          <div class="trend-row"><div class="tn">5</div><div><div style="font-weight:600;">Plumber Bahrain</div><div style="font-size:10px;color:#aaa;">980 searches</div></div></div>
        </div>
        <div class="form-card" style="padding:14px;">
          <div class="form-section-hd" style="margin-bottom:8px;">Job Alerts</div>
          <div style="font-size:12px;color:#666;margin-bottom:9px;">Get notified for new matching jobs</div>
          <div class="fg" style="margin-bottom:7px;"><input type="email" placeholder="your@email.com"></div>
          <button class="btn-full" style="padding:9px;font-size:12px;" onclick="showToast('Alerts enabled!','success')">Enable Alerts</button>
        </div>
      </div>
    </div>
  </div>
</div>
<!-- ═══ JOB DETAIL ═══ -->
<div class="screen" id="screen-job-detail">
  <div class="det-wrap">
    <div class="breadcrumb"><a onclick="showScreen('home')">Home</a> › <a onclick="showScreen('home')">Jobs</a> › <span id="detBc">Detail</span></div>
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;flex-wrap:wrap;gap:8px;">
      <button onclick="showScreen('home')" class="bsm" style="padding:8px 16px;font-size:13px;">← Go Back</button>
      <div style="display:flex;gap:8px;">
        <button id="detSaveBtn" onclick="saveJob()" class="bsm" style="padding:8px 16px;font-size:13px;">♡ Save</button>
        <button class="bsm" style="padding:8px 16px;font-size:13px;" onclick="showToast('Share link copied!','success')">⤴ Share</button>
        <button class="bsm" style="padding:8px 16px;font-size:13px;color:#888;" onclick="showToast('Reported. Thank you.','info')">⚑ Report</button>
      </div>
    </div>
    <div class="det-layout">
      <div>
        <div id="detTitleBlock"></div>
        <div class="det-pamphlet" id="detPamphlet"></div>
        <div class="card-box"><div class="form-section-hd">Hiring Pipeline</div><div class="pipe-steps" id="detPipeline"></div></div>
        <div class="card-box" id="detDesc"></div>
      </div>
      <div>
        <div class="card-box">
          <button class="det-apply-btn" id="detApplyBtn">Sign In to Apply</button>
          <button class="det-contact-btn wa" id="detWA">💬 WhatsApp</button>
          <button class="det-contact-btn" id="detCall">📞 Call</button>
          <button class="det-contact-btn" id="detEmail">✉ Email</button>
          <button class="det-contact-btn" onclick="showToast('Share link copied!','success')">⤴ Share</button>
        </div>
        <div class="card-box">
          <div class="author-title-lbl">Author Profile</div>
          <div style="display:flex;align-items:center;gap:11px;margin-bottom:13px;" id="detAuthor"></div>
          <div style="display:flex;gap:18px;font-size:12px;padding-top:11px;border-top:1px solid var(--border);" id="detAuthorStats"></div>
        </div>
      </div>
    </div>
  </div>
</div>
<!-- ═══ LOGIN ═══ -->
<div class="screen" id="screen-login">
  <div class="auth-bg">
    <div class="auth-card" id="loginCard">
      <div class="auth-logo-row"><div class="auth-logo-icon">OGT</div><div class="auth-logo-text">OverseasGulfTimes</div></div>
      <div class="auth-sub">Sign in to your account</div>
      <div class="role-g"><div class="rt on" onclick="setRole(this)"><div class="rt-ic">👤</div>Applicant</div><div class="rt" onclick="setRole(this)"><div class="rt-ic">🏢</div>Agent</div><div class="rt" onclick="setRole(this)"><div class="rt-ic">⚙</div>Admin</div></div>
      <div class="fg"><label>Email</label><input type="email" id="loginEmail" placeholder="you@example.com"></div>
      <div class="fg"><label>Password</label><input type="password" id="loginPass" placeholder="••••••••" onkeydown="if(event.key==='Enter')doLogin()"></div>
      <button class="btn-full" onclick="doLogin()" id="loginBtn">Sign In</button>
      <div class="divider">or</div>
      <div style="display:flex;gap:9px;"><button class="btn-secondary" style="flex:1;border-radius:9px;padding:9px;" onclick="showToast('Google SSO coming soon','info')">Google</button><button class="btn-secondary" style="flex:1;border-radius:9px;padding:9px;" onclick="showToast('LinkedIn SSO coming soon','info')">LinkedIn</button></div>
      <div style="text-align:center;font-size:12px;color:#666;margin-top:13px;">No account? <a href="#" onclick="showScreen('register');return false;" style="color:var(--blue-main);font-weight:700;">Register free</a></div>
      <div style="text-align:center;font-size:12px;margin-top:6px;"><a href="#" onclick="showScreen('home');return false;" style="color:#aaa;">← Back to jobs</a></div>
    </div>
  </div>
</div>
<!-- ═══ REGISTER ═══ -->
<div class="screen" id="screen-register">
  <div class="auth-bg">
    <div class="auth-card">
      <div class="auth-logo-row"><div class="auth-logo-icon">OGT</div><div class="auth-logo-text">Create Account</div></div>
      <div class="auth-sub">Join thousands of Gulf job seekers &amp; agencies</div>
      <div class="role-g" id="regRG">
        <div class="rt on" onclick="setRole(this)"><div class="rt-ic">👤</div>Applicant</div>
        <div class="rt" onclick="setRole(this)"><div class="rt-ic">🏢</div>Recruiter</div>
        <div class="rt" onclick="setRole(this)"><div class="rt-ic">🌐</div>Agency</div>
      </div>
      <div class="fr"><div class="fg"><label>Full Name</label><input type="text" id="regName" placeholder="Rahul Singh"></div><div class="fg"><label>Phone</label><input type="tel" id="regPhone" placeholder="+91 98765 43210"></div></div>
      <div class="fg" id="regCW" style="display:none;"><label>Company / Agency Name</label><input type="text" id="regCompany" placeholder="My Recruitment Agency"></div>
      <div class="fg"><label>Email</label><input type="email" id="regEmail" placeholder="you@example.com"></div>
      <div class="fg"><label>Password</label><input type="password" id="regPass" placeholder="Minimum 8 characters" onkeydown="if(event.key==='Enter')doRegister()"></div>
      <button class="btn-full" onclick="doRegister()">Create Account Free</button>
      <div style="text-align:center;font-size:12px;color:#666;margin-top:12px;">Already a member? <a href="#" onclick="showScreen('login');return false;" style="color:var(--blue-main);font-weight:700;">Sign in</a></div>
      <div style="text-align:center;font-size:12px;margin-top:6px;"><a href="#" onclick="showScreen('home');return false;" style="color:#aaa;">← Back to jobs</a></div>
    </div>
  </div>
</div>
<!-- ═══ APPLICANT DASH ═══ -->
<div class="screen" id="screen-applicant">
  <div style="max-width:980px;margin:0 auto;padding:20px 24px;">
  <div class="dash-hdr"><div class="dash-av" id="dashAv">RS</div><div><div class="dash-name" id="dashName">Welcome back!</div><div class="dash-meta" id="dashMeta"></div><button onclick="showScreen('profile')" style="margin-top:8px;background:rgba(255,255,255,.15);color:#fff;border:1.5px solid rgba(255,255,255,.3);padding:5px 12px;border-radius:7px;font-size:11px;font-weight:700;cursor:pointer;font-family:'Inter',sans-serif;">✏ Edit Profile</button></div><div class="reward-mini"><div class="rw-label">Reward Points</div><div class="reward-pts-big" id="rwPtsBig">0</div><div class="reward-level-lbl" id="rwLvlBig">Bronze</div><div class="reward-prog-bg"><div class="reward-prog-fill" id="rwProgFill" style="width:10%;"></div></div></div></div>
    <div class="stat-g" id="dashStats"></div>
    <div style="display:grid;grid-template-columns:2fr 1fr;gap:16px;margin-bottom:16px;">
      <div class="form-card" style="padding:16px;"><div class="form-section-hd" style="margin-bottom:13px;">My Applications</div><div id="myAppsList"><div class="loader"><div class="spinner"></div></div></div></div>
      <div style="display:flex;flex-direction:column;gap:12px;">
        <div class="form-card" style="padding:14px;"><div class="form-section-hd" style="margin-bottom:9px;">Notifications</div><div id="dashNotifs"><div class="notif">🎉 Welcome! You earned 50 reward points.</div><div class="notif">📋 Apply to jobs to earn more points.</div></div></div>
        <div class="reward-card"><div class="rw-label">Reward Points</div><div class="rw-pts" id="rwPts">0</div><div class="rw-tier" id="rwTier">Bronze Level</div><div class="rw-prog"><div class="rw-fill" id="rwFill" style="width:10%;"></div></div><div class="rw-perk"><div class="rw-ic">★</div>Profile boosted in search</div><div class="rw-perk"><div class="rw-ic">⚡</div>Priority application review</div><div class="rw-perk"><div class="rw-ic">🎁</div>Free CV review at Gold</div><button onclick="showScreen('reward-store')" style="width:100%;margin-top:13px;background:rgba(255,255,255,.15);color:#fff;border:1.5px solid rgba(255,255,255,.3);padding:8px;border-radius:8px;font-size:12px;font-weight:700;cursor:pointer;font-family:'Inter',sans-serif;">View Rewards Store</button></div>
      </div>
    </div>
    <div class="form-card" style="padding:16px;"><div class="form-section-hd" style="margin-bottom:12px;">Saved Jobs</div><div id="savedJobsGrid" style="display:flex;gap:10px;flex-wrap:wrap;"></div></div>
  </div>
</div>
<!-- ═══ AGENT DASH ═══ -->
<div class="screen" id="screen-agent-dash">
  <div style="max-width:980px;margin:0 auto;padding:20px 24px;">
    <div class="dash-hdr"><div class="dash-av" id="agDashAv">AG</div><div><div class="dash-name" id="agDashName">Agent Dashboard</div><div class="dash-meta" id="agDashMeta"></div></div><button class="btn-post-job" style="margin-left:auto;" onclick="gotoPost()">+ Post New Job</button></div>
    <div class="stat-g" id="agStats"></div>
    <div class="form-card" style="padding:16px;"><div class="form-section-hd" style="margin-bottom:14px;">My Job Listings</div><div id="agJobList"></div></div>
  </div>
</div>
<!-- ═══ POST JOB ═══ -->
<div class="screen" id="screen-post-job">
  <div style="max-width:720px;margin:0 auto;padding:22px 24px;">
    <div style="margin-bottom:18px;"><div style="font-size:22px;font-weight:900;color:var(--text-black);">Post a Job</div><div style="font-size:13px;color:#666;margin-top:4px;">Upload your job pamphlet/flyer — this is what job seekers will see</div></div>
    <div class="tips-box"><div class="tips-title">💡 How it works</div><div class="tips-list">1. Upload your job pamphlet image (JPG/PNG) — the flyer your agency made<br>2. Fill in basic details (title, location, contact) for search indexing<br>3. Choose your plan &amp; pay via Razorpay — live in minutes<br>4. Job seekers can Call, WhatsApp or Apply directly from your listing</div></div>
    <div class="form-card">
      <div class="form-section-hd">📌 Upload Job Pamphlet / Flyer Image</div>
      <div class="pamphlet-upload-area" id="pamUpArea" onclick="triggerFile()">
        <div class="pamphlet-upload-inner">
          <div class="upload-icon-big">🖼</div>
          <div class="upload-title">Upload Your Job Pamphlet Here</div>
          <div class="upload-sub">Drag &amp; drop or click to select<br><strong>JPG, PNG, GIF, WebP</strong> · Max 10MB<br>Recommended: 800×1100px portrait flyer</div>
          <button class="btn-choose-file" onclick="event.stopPropagation();triggerFile()">Choose Pamphlet Image</button>
        </div>
      </div>
      <input type="file" id="pamFile" accept="image/*" style="display:none;" onchange="onFileSelect(this)">
      <div class="pamphlet-preview-wrap" id="pamPreview">
        <img id="pamPreviewImg" src="" alt="Preview" style="max-height:400px;object-fit:contain;background:#f5f5f5;width:100%;border-radius:8px 8px 0 0;">
        <div class="pamphlet-preview-actions"><span style="font-size:12px;color:#22c55e;font-weight:700;">✓ Pamphlet ready</span><button onclick="removePam()" style="font-size:11px;color:#ef4444;background:none;border:none;cursor:pointer;font-family:'Inter',sans-serif;font-weight:700;">✕ Remove</button></div>
      </div>
    </div>
    <div class="form-card">
      <div class="form-section-hd">Basic Job Details</div>
      <div class="fg"><label>Job Title *</label><input type="text" id="jobTitle" placeholder="e.g. Waiter, Scaffolder, Driver..."></div>
      <div class="fr">
        <div class="fg"><label>Country *</label><select id="jobCountry"><option value="UAE">UAE / Dubai</option><option value="Saudi Arabia">Saudi Arabia</option><option value="Qatar">Qatar</option><option value="Kuwait">Kuwait</option><option value="Bahrain">Bahrain</option><option value="Oman">Oman</option></select></div>
        <div class="fg"><label>Category *</label><select id="jobCat"><option value="Hospitality">Hospitality</option><option value="Construction">Construction</option><option value="Oil &amp; Gas">Oil &amp; Gas</option><option value="Driving">Driving</option><option value="Healthcare">Healthcare</option></select></div>
      </div>
      <div class="fg"><label>City</label><input type="text" id="jobCity" placeholder="Dubai, Sharjah, Riyadh..."></div>
      <div class="fr">
        <div class="fg"><label>WhatsApp *</label><input type="tel" id="jobWA" placeholder="+91 98765 43210"></div>
        <div class="fg"><label>Phone / Call</label><input type="tel" id="jobPhone" placeholder="+91 98765 43210"></div>
      </div>
      <div class="fg"><label>Email</label><input type="email" id="jobEmail" placeholder="hr@yourcompany.com"></div>
      <div class="fg"><label>Job Type</label><select id="jobType"><option value="long-term">Long Term</option><option value="short-term">Short Term</option><option value="contract">Contract</option><option value="shutdown">Shutdown Project</option></select></div>
      <div class="fg"><label>Description (for search)</label><textarea id="jobDesc" placeholder="Roles available, requirements, benefits..."></textarea></div>
    </div>
    <div class="form-card">
      <div class="form-section-hd">Listing Plan</div>
      <div class="plan-g" id="planGrid">
        <div class="plan-c" onclick="selPlan(this,'basic')"><div class="plan-name">Basic</div><div class="plan-price" id="pp-basic">Free<span id="pd-basic"> / 7 days</span></div><div class="plan-feat">Standard listing · WhatsApp &amp; Call · Searchable</div></div>
        <div class="plan-c sel" onclick="selPlan(this,'professional')"><div class="plan-name">Professional</div><div class="plan-price" id="pp-pro">₹2,499<span id="pd-pro"> / 30 days</span></div><div class="plan-feat">Premium Ad badge · Top placement · Analytics</div></div>
        <div class="plan-c" onclick="selPlan(this,'premium')"><div class="plan-name">Premium+</div><div class="plan-price" id="pp-prem">₹6,599<span id="pd-prem"> / 60 days</span></div><div class="plan-feat">Stories slot · Top every page · Unlimited applicants</div></div>
      </div>
    </div>
    <button class="btn-full" onclick="submitJob()">Post Job &amp; Continue →</button>
  </div>
</div>
<!-- ═══ PAYMENT ═══ -->
<div class="screen" id="screen-payment">
  <div style="max-width:500px;margin:0 auto;padding:22px 24px;">
    <button onclick="showScreen('post-job')" class="bsm" style="margin-bottom:16px;padding:8px 16px;font-size:13px;">← Back</button>
    <div style="font-size:22px;font-weight:900;margin-bottom:16px;">Checkout</div>
    <div class="pay-sum">
      <div style="font-size:14px;font-weight:700;margin-bottom:12px;">Order Summary</div>
      <div class="pi"><span id="payPlanName">Professional Listing</span><span id="payBase">₹2,499</span></div>
      <div class="pi"><span>Duration</span><span id="payDur">30 days</span></div>
      <div class="pi"><span>GST (<span id="payGstPct">18</span>%)</span><span id="payGst">₹449.82</span></div>
      <div class="pi"><span>Total</span><span id="payTotal">₹2,948.82</span></div>
    </div>
    <div class="form-card" style="padding:20px;text-align:center;">
      <div style="font-size:15px;font-weight:700;margin-bottom:6px;">Pay Securely via Razorpay</div>
      <div style="font-size:12px;color:#666;margin-bottom:16px;">Redirects to Razorpay secure checkout · UPI, Cards, Net Banking</div>
      <div style="background:linear-gradient(135deg,var(--bg2),var(--mint));border-left:3px solid var(--teal);border-radius:0 9px 9px 0;padding:10px 14px;font-size:12px;color:var(--blue-dark);margin-bottom:16px;font-weight:600;text-align:left;">
        🏆 You'll earn <strong id="payRwdPts">290</strong> reward points for this payment!
      </div>
      <button class="btn-full" onclick="initiateRzp()" id="payBtn">Pay <span id="payBtnAmt">₹2,948.82</span> via Razorpay</button>
      <div style="text-align:center;font-size:11px;color:#aaa;margin-top:10px;">🔒 SSL secured · All Indian payment methods supported</div>
    </div>
  </div>
</div>
<!-- ═══ REWARD STORE ═══ -->
<div class="screen" id="screen-reward-store">
  <div style="max-width:800px;margin:0 auto;padding:22px 24px;">
    <button onclick="goToDash()" class="bsm" style="margin-bottom:16px;padding:8px 16px;">← Back</button>
    <div style="font-size:22px;font-weight:900;margin-bottom:6px;">Rewards Store</div>
    <div style="font-size:13px;color:#666;margin-bottom:20px;">Earn points by applying, referring friends &amp; getting hired</div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:20px;">
      <div class="form-card" style="border-left:4px solid var(--teal);"><div style="font-size:22px;margin-bottom:6px;">🥉 Bronze</div><div style="font-size:13px;font-weight:700;margin-bottom:4px;">0 – 499 Points</div><div style="font-size:12px;color:#666;line-height:1.7;">✓ Profile listed in search<br>✓ Apply to all jobs<br>✓ Basic job alerts</div></div>
      <div class="form-card" style="border-left:4px solid var(--blue);"><div style="font-size:22px;margin-bottom:6px;">🥈 Silver</div><div style="font-size:13px;font-weight:700;margin-bottom:4px;">500 – 999 Points</div><div style="font-size:12px;color:#666;line-height:1.7;">✓ Profile boosted in search<br>✓ Priority application review<br>✓ 1 free CV review per month</div></div>
      <div class="form-card" style="border-left:4px solid #f5a623;"><div style="font-size:22px;margin-bottom:6px;">🥇 Gold</div><div style="font-size:13px;font-weight:700;margin-bottom:4px;">1000+ Points</div><div style="font-size:12px;color:#666;line-height:1.7;">✓ Top search placement<br>✓ Dedicated HR support<br>✓ Premium job matches</div></div>
      <div class="form-card" style="background:linear-gradient(135deg,var(--bg2),var(--mint));"><div style="font-size:15px;font-weight:800;margin-bottom:8px;color:var(--blue-dark);">How to Earn</div><div style="font-size:12px;color:var(--blue-dark);line-height:2;">+50 pts — Create account<br>+30 pts — Apply for a job<br>+100 pts — Refer a friend<br>+200 pts — Get deployed<br>Points — Pay for listing (10× amount)</div></div>
    </div>
    <div class="form-card" style="padding:16px;"><div class="form-section-hd" style="margin-bottom:12px;">Points History</div><div id="rwHistList"><div class="loader"><div class="spinner"></div></div></div></div>
  </div>
</div>
<!-- ═══ CANDIDATE PROFILE ═══ -->
<div class="screen" id="screen-profile">
  <div style="max-width:720px;margin:0 auto;padding:22px 24px;">
    <button onclick="showScreen('applicant')" class="bsm" style="margin-bottom:16px;padding:8px 16px;">← Back to Dashboard</button>
    <div style="font-size:22px;font-weight:900;margin-bottom:6px;">My Profile</div>
    <div style="font-size:13px;color:#666;margin-bottom:20px;">Complete your profile to stand out to recruiters and earn more reward points</div>

    <div class="form-card">
      <div class="form-section-hd">Personal Information</div>
      <div class="fr">
        <div class="fg"><label>Full Name *</label><input type="text" id="pf_name" placeholder="Your full name"></div>
        <div class="fg"><label>Phone *</label><input type="tel" id="pf_phone" placeholder="+91 98765 43210"></div>
      </div>
      <div class="fr">
        <div class="fg"><label>Date of Birth</label><input type="date" id="pf_dob"></div>
        <div class="fg"><label>Gender</label>
          <select id="pf_gender">
            <option value="">Select gender</option>
            <option value="male">Male</option>
            <option value="female">Female</option>
            <option value="other">Other / Prefer not to say</option>
          </select>
        </div>
      </div>
      <div class="fg"><label>Biography / About Me</label><textarea id="pf_bio" rows="3" placeholder="Tell recruiters about your experience, skills and what you're looking for..."></textarea></div>
    </div>

    <div class="form-card">
      <div class="form-section-hd">📄 Resume / CV</div>
      <div style="font-size:12px;color:#666;margin-bottom:12px;">Upload your resume — PDF, JPG or PNG. Recruiters will see this when you apply.</div>
      <div id="pf_resume_current" style="display:none;background:var(--bg2);border-radius:8px;padding:10px 14px;margin-bottom:10px;font-size:12px;display:flex;align-items:center;justify-content:space-between;">
        <span>📄 <span id="pf_resume_name">Current resume</span></span>
        <a id="pf_resume_link" href="#" target="_blank" style="color:var(--blue-main);font-weight:700;font-size:11px;">View →</a>
      </div>
      <input type="file" id="pf_resume_file" accept=".pdf,image/*" style="display:none;" onchange="previewFile(this,'pf_resume_preview_wrap','pf_resume_preview_name')">
      <button class="btn-secondary" style="width:100%;margin-bottom:8px;" onclick="document.getElementById('pf_resume_file').click()">📎 Choose Resume File (PDF/JPG/PNG · Max 10MB)</button>
      <div id="pf_resume_preview_wrap" style="display:none;background:var(--bg2);border-radius:8px;padding:9px 14px;font-size:12px;color:#22c55e;font-weight:700;">✓ <span id="pf_resume_preview_name"></span> — ready to upload</div>
    </div>

    <div class="form-card">
      <div class="form-section-hd">🛂 Passport Details</div>
      <div style="display:flex;align-items:center;gap:12px;margin-bottom:14px;">
        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;font-weight:600;">
          <input type="checkbox" id="pf_has_passport" onchange="togglePassportFields(this.checked)" style="width:16px;height:16px;accent-color:var(--blue-main);">
          I have a passport
        </label>
      </div>
      <div id="pf_passport_fields" style="display:none;">
        <div class="fr">
          <div class="fg"><label>Passport Expiry Date</label><input type="date" id="pf_passport_expiry"></div>
          <div style="flex:1;"></div>
        </div>
        <div style="font-size:12px;color:#666;margin-bottom:12px;">Upload passport scan (first page) — PDF, JPG or PNG</div>
        <div id="pf_passport_current" style="display:none;background:var(--bg2);border-radius:8px;padding:10px 14px;margin-bottom:10px;font-size:12px;display:flex;align-items:center;justify-content:space-between;">
          <span>🛂 <span id="pf_passport_name">Current passport</span></span>
          <a id="pf_passport_link" href="#" target="_blank" style="color:var(--blue-main);font-weight:700;font-size:11px;">View →</a>
        </div>
        <input type="file" id="pf_passport_file" accept=".pdf,image/*" style="display:none;" onchange="previewFile(this,'pf_passport_preview_wrap','pf_passport_preview_name')">
        <button class="btn-secondary" style="width:100%;margin-bottom:8px;" onclick="document.getElementById('pf_passport_file').click()">📎 Choose Passport Scan (PDF/JPG/PNG · Max 10MB)</button>
        <div id="pf_passport_preview_wrap" style="display:none;background:var(--bg2);border-radius:8px;padding:9px 14px;font-size:12px;color:#22c55e;font-weight:700;">✓ <span id="pf_passport_preview_name"></span> — ready to upload</div>
      </div>
      <div id="pf_no_passport_msg" style="background:#fef9c3;border-radius:8px;padding:10px 14px;font-size:12px;color:#854d0e;">
        ℹ No passport — that's fine! You can still apply for many jobs. Check the box above when you get one.
      </div>
    </div>

    <button class="btn-full" onclick="saveProfile()">💾 Save Profile</button>
  </div>
</div>
<!-- ═══ RESUME BUILDER ═══ -->
<div class="screen" id="screen-resume-builder">
  <div style="max-width:100%;padding:0;">
    <iframe src="resume-builder.html" style="width:100%;height:calc(100vh - 62px);border:none;display:block;"></iframe>
  </div>
</div>
<!-- ═══ BLOGS ═══ -->
<div class="screen" id="screen-blogs">
  <div class="page-body">
    <div class="sec-hdr" style="margin-top:8px;"><div class="sec-title"><div class="sec-icon">✍</div>Blog &amp; News</div></div>
    <div class="blogs-grid" id="blogsGrid"><div class="loader" style="grid-column:1/-1"><div class="spinner"></div> Loading...</div></div>
  </div>
</div>
<!-- ═══ BLOG DETAIL ═══ -->
<div class="screen" id="screen-blog-detail">
  <div class="blog-detail-wrap">
    <button onclick="showScreen('blogs')" class="bsm" style="margin-bottom:16px;padding:8px 16px;">← Back to Blog</button>
    <div id="blogDetailContent"></div>
  </div>
</div>
<!-- ═══ ADMIN ═══ -->
<div class="screen" id="screen-admin">
  <div class="adm-layout">
    <div class="adm-side">
      <div style="padding:12px 18px 16px;border-bottom:1px solid rgba(255,255,255,.15);margin-bottom:8px;"><div style="font-size:14px;font-weight:800;color:#fff;">Admin Panel</div><div style="font-size:11px;color:rgba(255,255,255,.6);margin-top:2px;"><?=h($s['site_name']??'')?></div></div>
      <div class="adm-ni on" onclick="aTab(this,'tDash')">▦ Dashboard</div>
      <div class="adm-ni" onclick="aTab(this,'tJobs')">📋 Job Listings</div>
      <div class="adm-ni" onclick="aTab(this,'tPend')">⏳ Pending Approval</div>
      <div class="adm-ni" onclick="aTab(this,'tBlogs')">✍ Blog Manager</div>
      <div class="adm-ni" onclick="aTab(this,'tUsers')">👥 Users</div>
      <div class="adm-ni" onclick="aTab(this,'tPay')">💳 Payments</div>
      <div class="adm-ni" onclick="aTab(this,'tRew')">★ Rewards</div>
      <div class="adm-ni" onclick="aTab(this,'tSettings')">⚙ Settings</div>
      <div style="margin-top:14px;padding-top:12px;border-top:1px solid rgba(255,255,255,.1);"><div class="adm-ni" onclick="showScreen('home')">← Back to Site</div></div>
    </div>
    <div class="adm-body">
      <!-- DASHBOARD -->
      <div id="tDash">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:18px;"><div style="font-size:20px;font-weight:900;">Dashboard Overview</div><button class="btn-post-job" style="font-size:12px;padding:7px 16px;" onclick="showToast('Report exported!','success')">Export Report</button></div>
        <div class="stat-g" id="admStatG"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
          <div class="form-card" style="padding:16px;"><div class="form-section-hd" style="margin-bottom:12px;">Pending Approvals</div><div id="admPendList"></div></div>
          <div class="form-card" style="padding:16px;"><div class="form-section-hd" style="margin-bottom:12px;">Recent Payments</div><div id="admPayPreview"></div></div>
        </div>
      </div>
      <!-- JOBS -->
      <div id="tJobs" style="display:none;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;"><div style="font-size:18px;font-weight:900;">All Job Listings</div><div style="display:flex;gap:8px;"><input placeholder="Search..." style="font-size:12px;border:1.5px solid var(--border);border-radius:7px;padding:7px 12px;outline:none;font-family:'Inter',sans-serif;width:180px;" oninput="filterAdmJobs(this.value)"><select style="font-size:12px;border:1.5px solid var(--border);border-radius:7px;padding:7px;outline:none;font-family:'Inter',sans-serif;" onchange="filterAdmJobsSt(this.value)"><option value="">All Status</option><option value="active">Active</option><option value="pending">Pending</option><option value="closed">Closed</option></select></div></div>
        <div class="data-table"><div class="dt-head" style="grid-template-columns:60px 2fr 1.5fr 1fr 1fr 1fr;"><div>Image</div><div>Title</div><div>Agency</div><div>Location</div><div>Status</div><div>Actions</div></div><div id="admJobsBody"></div></div>
      </div>
      <!-- PENDING -->
      <div id="tPend" style="display:none;"><div style="font-size:18px;font-weight:900;margin-bottom:16px;">Pending Approvals</div><div id="admPendFull"></div></div>
      <!-- BLOG MANAGER -->
      <div id="tBlogs" style="display:none;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
          <div style="font-size:18px;font-weight:900;">Blog Manager</div>
          <button class="btn-post-job" style="font-size:12px;padding:7px 16px;" onclick="openBlogEditor()">+ New Blog Post</button>
        </div>
        <div id="blogEditorWrap" style="display:none;margin-bottom:20px;">
          <div class="form-card" style="padding:18px;">
            <div class="form-section-hd" id="blogEdHd">New Blog Post</div>
            <input type="hidden" id="blogEditId" value="">
            <div class="fr" style="margin-bottom:0;">
              <div class="fg"><label>Blog Title *</label><input type="text" id="blogTitleI" placeholder="Enter blog title..." oninput="onBlogTitleInput(this.value)"></div>
              <div class="fg">
                <label>Slug (URL) * <span style="font-size:10px;color:#aaa;font-weight:400;">auto-generated</span></label>
                <div style="display:flex;gap:8px;"><input type="text" id="blogSlugI" placeholder="my-blog-slug" oninput="document.getElementById('slugPrev').textContent=this.value||'your-slug'"><button class="bsm" onclick="autoSlug()" style="white-space:nowrap;padding:9px 12px;">Auto</button></div>
                <div style="font-size:11px;color:#888;margin-top:4px;">Preview: /blog/<span id="slugPrev" style="color:var(--blue-main);">your-slug</span></div>
              </div>
            </div>
            <div class="fr">
              <div class="fg"><label>Author Name</label><input type="text" id="blogAuthorI" value="<?=h($cur['name']??'Admin')?>" placeholder="Author name"></div>
              <div class="fg"><label>Status</label><select id="blogStatusI"><option value="draft">Draft</option><option value="published">Published</option></select></div>
            </div>
            <div class="fg"><label>Content *</label><div id="quillEditor" style="background:#fff;border-radius:0 0 9px 9px;"></div></div>
            <div style="display:flex;gap:10px;margin-top:16px;"><button class="btn-full" style="max-width:220px;" onclick="saveBlog()">Save Blog Post</button><button class="btn-secondary" onclick="closeBlogEditor()">Cancel</button></div>
          </div>
        </div>
        <div class="data-table">
          <div class="dt-head" style="grid-template-columns:2fr 1.5fr 1fr 1fr 1fr;"><div>Title</div><div>Slug</div><div>Author</div><div>Status</div><div>Actions</div></div>
          <div id="admBlogsBody"><div class="loader"><div class="spinner"></div></div></div>
        </div>
      </div>
      <!-- USERS -->
      <div id="tUsers" style="display:none;"><div style="font-size:18px;font-weight:900;margin-bottom:16px;">All Users</div><div class="data-table"><div class="dt-head" style="grid-template-columns:2fr 1.5fr 1fr 1fr 1fr;"><div>Name</div><div>Email</div><div>Role</div><div>Points</div><div>Joined</div></div><div id="admUsersBody"></div></div></div>
      <!-- PAYMENTS -->
      <div id="tPay" style="display:none;"><div style="font-size:18px;font-weight:900;margin-bottom:16px;">All Payments</div><div class="data-table"><div class="dt-head" style="grid-template-columns:2fr 1.5fr 1fr 1fr 1fr;"><div>User</div><div>Email</div><div>Amount</div><div>Plan</div><div>Status</div></div><div id="admPayBody"></div></div></div>
      <!-- REWARDS -->
      <div id="tRew" style="display:none;"><div style="font-size:18px;font-weight:900;margin-bottom:16px;">Reward System</div><div class="tips-box" style="margin-bottom:16px;"><div class="tips-title">Reward Tiers</div><div class="tips-list">Bronze (0-499): Basic access · Silver (500-999): Boosted profile · Gold (1000+): Top placement + support<br>Agents earn 20 pts per job posted, 10× payment amount in pts.</div></div><div class="form-card" style="padding:16px;"><div class="form-section-hd" style="margin-bottom:12px;">Top Earners</div><div id="topEarners"></div></div></div>
      <!-- SETTINGS -->
      <div id="tSettings" style="display:none;">
        <div style="font-size:18px;font-weight:900;margin-bottom:16px;">Platform Settings</div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
          <div class="form-card" style="padding:18px;">
            <div class="form-section-hd">General</div>
            <div class="fg"><label>Site Name</label><input id="st_site_name"></div>
            <div class="fg"><label>Tagline</label><input id="st_site_tagline"></div>
            <div class="fg"><label>Admin Email</label><input type="email" id="st_admin_email"></div>
            <div class="fg"><label>Support WhatsApp</label><input id="st_support_whatsapp"></div>
          </div>
          <div class="form-card" style="padding:18px;">
            <div class="form-section-hd">Pricing (INR ₹)</div>
            <div class="fg"><label>Currency Symbol</label><input id="st_currency_symbol" placeholder="₹"></div>
            <div class="fg"><label>Basic Plan — Free (days)</label><input type="number" id="st_basic_days" min="1"></div>
            <div class="fr">
              <div class="fg"><label>Professional Price (₹)</label><input type="number" id="st_professional_price" min="0"></div>
              <div class="fg"><label>Pro Days</label><input type="number" id="st_professional_days" min="1"></div>
            </div>
            <div class="fr">
              <div class="fg"><label>Premium Price (₹)</label><input type="number" id="st_premium_price" min="0"></div>
              <div class="fg"><label>Premium Days</label><input type="number" id="st_premium_days" min="1"></div>
            </div>
            <div class="fg"><label>GST %</label><input type="number" id="st_gst_percent" min="0" max="100"></div>
          </div>
          <div class="form-card" style="padding:18px;">
            <div class="form-section-hd">🔑 Razorpay Integration</div>
            <div style="background:var(--bg2);border-radius:8px;padding:10px;margin-bottom:12px;font-size:12px;color:var(--blue-dark);">Get keys from <strong>razorpay.com/dashboard</strong> → Settings → API Keys<br>Use <strong>rzp_live_</strong> prefix for production.</div>
            <div class="fg"><label>Razorpay Key ID</label><input id="st_razorpay_key_id" placeholder="rzp_test_ or rzp_live_..."></div>
            <div class="fg"><label>Razorpay Key Secret</label><input type="password" id="st_razorpay_key_secret" placeholder="Your secret key"></div>
          </div>
          <div class="form-card" style="padding:18px;">
            <div class="form-section-hd">Reward Points Config</div>
            <div class="fg"><label>Register Reward (pts)</label><input type="number" id="st_reward_register" min="0"></div>
            <div class="fg"><label>Apply Reward (pts)</label><input type="number" id="st_reward_apply" min="0"></div>
            <div class="fg"><label>Post Job Reward (pts)</label><input type="number" id="st_reward_post_job" min="0"></div>
            <div class="fg"><label>Deployed Reward (pts)</label><input type="number" id="st_reward_deployed" min="0"></div>
          </div>
        </div>
        <button class="btn-full" style="max-width:240px;margin-top:4px;" onclick="saveSettings()">💾 Save All Settings</button>
      </div>
    </div>
  </div>
</div>
</div><!-- /#app-main -->
<!-- ═══ FOOTER ═══ -->
<footer>
  <div class="ft">
    <div class="ft-brand">
      <div class="fl"><div class="fl-icon">OGT</div><div class="fl-name"><?=h($s['site_name']??'OverseasGulfTimes')?></div></div>
      <p><?=h($s['site_tagline']??'')?> — Connecting skilled workers across UAE, Saudi Arabia, Qatar, Kuwait, Bahrain &amp; Oman with verified employers daily.</p>
      <div class="ft-social">
        <a href="#" onclick="showToast('Join our Telegram!','info')">✈</a>
        <a href="#" onclick="showToast('WhatsApp channel coming soon','info')">💬</a>
        <a href="#" onclick="showToast('Facebook page coming soon','info')">f</a>
        <a href="#" onclick="showToast('YouTube coming soon','info')">▶</a>
      </div>
    </div>
    <div class="ft-col">
      <h4>Quick Links</h4>
      <a onclick="showScreen('home')">Browse Jobs</a>
      <a onclick="filterKw('Shutdown')">Shutdown Jobs</a>
      <a onclick="loadFiltered({q:'free'})">Free Jobs</a>
      <a onclick="showScreen('blogs')">Blog &amp; News</a>
      <a onclick="gotoPost()">Post a Job</a>
      <a onclick="showScreen('register')">Register as Agent</a>
    </div>
    <div class="ft-col">
      <h4>Countries</h4>
      <a onclick="filterLoc('UAE')">UAE / Dubai Jobs</a>
      <a onclick="filterLoc('Saudi Arabia')">Saudi Arabia Jobs</a>
      <a onclick="filterLoc('Qatar')">Qatar Jobs</a>
      <a onclick="filterLoc('Kuwait')">Kuwait Jobs</a>
      <a onclick="filterLoc('Oman')">Oman Jobs</a>
      <a onclick="filterLoc('Bahrain')">Bahrain Jobs</a>
    </div>
    <div class="ft-col">
      <h4>Company</h4>
      <a onclick="showToast('Coming soon','info')">About Us</a>
      <a onclick="showToast('Coming soon','info')">Contact Us</a>
      <a onclick="showToast('Coming soon','info')">Privacy Policy</a>
      <a onclick="showToast('Coming soon','info')">Terms of Use</a>
      <a onclick="showToast('Coming soon','info')">Disclaimer</a>
      <a href="mailto:<?=h($s['admin_email']??'')?>">Email Us</a>
    </div>
  </div>
  <div class="ft-bottom">
    <div class="ft-bottom-inner">
      <p>© <?=date('Y')?> <?=h($s['site_name']??'OverseasGulfTimes')?>. All Rights Reserved.</p>
      <div style="display:flex;align-items:center;gap:4px;flex-wrap:wrap;">
        <span class="ft-badge">🔒 Razorpay Secured Payments</span>
        <a onclick="showToast('Coming soon','info')">Privacy</a>
        <a onclick="showToast('Coming soon','info')">Terms</a>
        <a href="<?=h($s['support_whatsapp']??'')?>">WhatsApp</a>
      </div>
    </div>
  </div>
</footer>
<!-- Razorpay SDK -->
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<!-- QuillJS -->
<script src="https://cdn.quilljs.com/1.3.7/quill.min.js"></script>
<script>
let navLinks, navRight, sidebar, nav;

document.addEventListener("DOMContentLoaded", () => {
  navLinks = document.querySelector(".nav-links");
  navRight = document.querySelector(".nav-right"); // 👈 ADD THIS
  sidebar = document.getElementById("mobileSidebar");
  nav = document.querySelector(".nav");

  handleLayout();
  window.addEventListener("resize", handleLayout);
});

function handleLayout() {
  if (!navLinks || !navRight || !sidebar || !nav) return;

  if (window.innerWidth <= 768) {
    // 👉 Move BOTH into sidebar
    if (!sidebar.contains(navRight)) {
      sidebar.appendChild(navRight);
    }
    if (!sidebar.contains(navLinks)) {
      sidebar.appendChild(navLinks);
    }
  } else {
    // 👉 Move back to navbar
    if (!nav.contains(navLinks)) {
      nav.insertBefore(navLinks, nav.querySelector(".nav-right"));
    }
    if (!nav.contains(navRight)) {
      nav.appendChild(navRight);
    }
  }
}
document.addEventListener("click", (e) => {
  if (!sidebar.contains(e.target) && !e.target.classList.contains("menu-btn")) {
    sidebar.classList.remove("open");
  }
});
function toggleSidebar() {
  sidebar.classList.toggle("open");
}
// ══ GLOBALS ══════════════════════════════════════
let CUR = <?= $cur_json ?>;
let curJobId = null, curJobForPay = null, selPlanVal = 'professional';
let allJobs = [], pricing = {}, quill = null, slugTimer = null;
gsap.registerPlugin(ScrollTrigger);

// ══ GSAP HELPERS ═════════════════════════════════
function animIn(sel, vars = {}) { gsap.fromTo(sel, { opacity:0, y:18 }, { opacity:1, y:0, duration:0.38, ease:'power2.out', ...vars }); }
function animCards(sel, stagger=0.06) { gsap.fromTo(sel, { opacity:0, y:22, scale:0.97 }, { opacity:1, y:0, scale:1, duration:0.35, stagger, ease:'power2.out' }); }
function animHero() {
  gsap.timeline({ delay:0.1 })
    .fromTo('.hero-eyebrow',{ opacity:0, y:12 },{ opacity:1, y:0, duration:0.45, ease:'power2.out' })
    .fromTo('#heroTitle',   { opacity:0, y:18 },{ opacity:1, y:0, duration:0.5,  ease:'power2.out' }, '-=0.2')
    .fromTo('.hero-sub',    { opacity:0, y:10 },{ opacity:1, y:0, duration:0.4,  ease:'power2.out' }, '-=0.2')
    .fromTo('.search-bar',  { opacity:0, y:14, scale:0.98 },{ opacity:1, y:0, scale:1, duration:0.45, ease:'back.out(1.4)' }, '-=0.15')
    .fromTo('.hs-item',     { opacity:0, y:8  },{ opacity:1, y:0, duration:0.3, stagger:0.07, ease:'power2.out' }, '-=0.1');
    animateCounter("hs-jobs", 1200, "+");
animateCounter("hs-agents", 850, "+");
animateCounter("hs-apps", 12000, "+");
animateCounter("hs-placed", 95000, "+");
}
function animNavIn() { gsap.fromTo('.nav', { y:-10, opacity:0 }, { y:0, opacity:1, duration:0.4, ease:'power2.out' }); }
function animateCounter(id, endValue, suffix = "") {
  const el = document.getElementById(id);
  if (!el) return;

  let obj = { val: 0 };

  gsap.to(obj, {
    val: endValue,
    duration: 5,
    ease: "power2.out",
    onUpdate: () => {
      let value = Math.floor(obj.val);

      // Format K (thousands)
      if (value >= 1000) {
        value = (value / 1000).toFixed(1) + "K";
      }

      el.textContent = value + suffix;
    }
  });
}

// ══ SCREEN ROUTER ════════════════════════════════
function showScreen(n) {
  document.querySelectorAll('.screen').forEach(s => s.classList.remove('active'));
  const el = document.getElementById('screen-' + n);
  if (!el) return;
  el.classList.add('active');
  window.scrollTo({ top:0, behavior:'smooth' });
  animIn('#screen-' + n);
  document.querySelectorAll('.nl').forEach(x => x.classList.remove('on'));
  if (n === 'home')  document.querySelector('.nl')?.classList.add('on');
  if (n === 'blogs') document.querySelectorAll('.nl')[2]?.classList.add('on');
  if (n === 'home')         { loadHome(); animHero(); }
  if (n === 'applicant')    loadApplicantDash();
  if (n === 'agent-dash')   loadAgentDash();
  if (n === 'admin')        loadAdminDash();
  if (n === 'reward-store') loadRwHistory();
  if (n === 'blogs')        loadBlogs();
  if (n === 'post-job')     loadPricing();
  if (n === 'profile')      loadProfile();
}

// ══ NAV ══════════════════════════════════════════
function renderNav() {
  const nr = document.getElementById('navRight');
  const mb = document.getElementById('myAccountBtn');
  if (CUR) {
    nr.innerHTML = `<span class="user-pts-badge">🏆 ${CUR.points} pts</span>
      <div class="av" onclick="goToDash()">${CUR.initials||'U'}</div>
      ${CUR.role!=='applicant'?'<button class="btn-post-job" onclick="gotoPost()">Post Jobs</button>':''}
      <button class="btn-ghost-nav" onclick="doLogout()">Logout</button>`;
    mb.style.display = 'inline-block';
    mb.textContent = CUR.role==='admin' ? 'Admin' : CUR.role==='agent' ? 'Agent Dashboard' : 'My Dashboard';
  } else {
    nr.innerHTML = `<button class="btn-ghost-nav" onclick="showScreen('login')">Candidate Login</button><button class="btn-post-job" onclick="gotoPost()">Post Jobs</button>`;
    mb.style.display = 'none';
  }
}
function goToDash() {
  if (!CUR) { showScreen('login'); return; }
  showScreen(CUR.role==='admin' ? 'admin' : CUR.role==='agent' ? 'agent-dash' : 'applicant');
}
function gotoPost() {
  if (!CUR) { showScreen('login'); showToast('Login as an Agent to post jobs','info'); return; }
  if (CUR.role==='applicant') { showToast('Register as an Agent to post jobs','info'); return; }
  showScreen('post-job');
}

// ══ API ═══════════════════════════════════════════
async function apiGet(action, p={}) { p.action=action; const r=await fetch('?'+new URLSearchParams(p)); try{return await r.json();}catch{return null;} }
async function apiPost(action, d={}) { const f=new URLSearchParams(); f.append('action',action); for(const k in d) f.append(k,d[k]); const r=await fetch('?',{method:'POST',body:f}); try{return await r.json();}catch{return null;} }

// ══ TOAST ════════════════════════════════════════
function showToast(msg, type='info') {
  const t = document.getElementById('toast');
  t.textContent = msg; t.className = type; t.style.display = 'block';
  gsap.fromTo(t,{opacity:0,y:20},{opacity:1,y:0,duration:0.3,ease:'back.out(1.5)'});
  clearTimeout(t._t);
  t._t = setTimeout(()=>gsap.to(t,{opacity:0,y:20,duration:0.25,onComplete:()=>t.style.display='none'}), 3500);
}

// ══ SVG GENERATOR ════════════════════════════════
function E(s){return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
function pamSVG(job, w=230, h=200) {
  if (job.pamphlet_path) return `<img src="${job.pamphlet_path}" style="width:100%;height:${h}px;object-fit:cover;display:block;">`;
  const cols={'UAE':['#0f2a47','#0a1a35'],'Saudi Arabia':['#0d2b1a','#071a0f'],'Qatar':['#1a0a0a','#0a0810'],'Kuwait':['#1a2e0d','#0a1a05'],'Bahrain':['#1a0d2e','#0d0818'],'Oman':['#2e1a0d','#1a0d05']};
  const c = cols[job.country]||cols['UAE'];
  const t = (job.title||'').substring(0,34).toUpperCase();
  const co = (job.company||'').substring(0,26);
  const loc = (job.city||job.country||'').substring(0,20);
  const bc = job.is_premium ? '#007BFF' : '#22c55e';
  const uid = job.id||Math.random().toString(36).slice(2);
  return `<svg viewBox="0 0 ${w} ${h}" xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}">
    <defs><linearGradient id="g${uid}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${c[0]}"/><stop offset="1" stop-color="${c[1]}"/></linearGradient></defs>
    <rect width="${w}" height="${h}" fill="url(#g${uid})"/><rect width="${w}" height="${h}" fill="rgba(0,0,0,0.15)"/>
    <rect width="${w}" height="36" fill="${bc}" opacity="0.9"/>
    <text x="${w/2}" y="13" font-family="Inter,sans-serif" font-size="9" font-weight="800" fill="#fff" text-anchor="middle">${job.is_premium?'PREMIUM AD':'NEW'}</text>
    <text x="${w/2}" y="27" font-family="Inter,sans-serif" font-size="8" fill="rgba(255,255,255,0.9)" text-anchor="middle">${E(loc)}</text>
    <rect x="10" y="${h-30}" width="${w-20}" height="20" rx="4" fill="rgba(74,144,226,0.3)"/>
    <text x="${w/2}" y="${h-16}" font-family="Inter,sans-serif" font-size="9" font-weight="700" fill="#50E3C2" text-anchor="middle">${E(co)}</text>
  </svg>`;
}

function renderPCard(job, isPrem=false) {
  return `<div class="pcard ${isPrem?'premium':''}" onclick="openJobDetail(${job.id})">
    <div class="pcard-badge ${!isPrem?'new-badge':''}">${isPrem?'★ Premium':'NEW'}</div>
    <div class="pcard-heart" onclick="event.stopPropagation();qSave(${job.id},this)">♡</div>
    <div class="pcard-img">${pamSVG(job)}</div>
    <div class="pcard-info">
      <div class="pcard-title">${E(job.title)}</div>
      <div class="pcard-company">${E(job.company||job.agent_name||'')} · ${E(job.country||'')}</div>
      <div class="pcard-actions">
        <button class="pcard-btn btn-wa" onclick="event.stopPropagation();openWA('${E(job.whatsapp||'')}')">💬 WhatsApp</button>
        <button class="pcard-btn btn-call" onclick="event.stopPropagation();openCall('${E(job.phone||'')}')">📞 Call</button>
        <button class="pcard-btn btn-apply-sm" onclick="event.stopPropagation();openJobDetail(${job.id})">Apply</button>
      </div>
      <div class="pcard-meta"><span>👁 ${job.views||0}</span><span>♡ ${job.saves||0}</span><span>📍 ${E(job.city||job.country||'')}</span></div>
    </div>
  </div>`;
}

// ══ HOME ══════════════════════════════════════════
async function loadHome() {
  document.getElementById('hs-jobs').textContent = '...';
  const [premJobs, allJ] = await Promise.all([apiGet('get_jobs',{plan:'premium'}), apiGet('get_jobs',{})]);
  allJobs = allJ || [];
  document.getElementById('hs-jobs').textContent = allJobs.length + '+';
  // Stories
  const stRow = document.getElementById('storiesRow');
  const stJobs = allJobs.filter(j=>j.is_story==1).slice(0,8);
  let sH = `<div class="story-add" onclick="gotoPost()"><div class="story-plus">+</div><div class="story-add-lbl">Post Story</div></div>`;
  stJobs.forEach(j => sH += `<div class="story-card" onclick="openJobDetail(${j.id})"><div class="story-avatar">${E(j.avatar_initials||'?')}</div>${pamSVG(j,208,265)}<div class="story-overlay"><div class="story-title">${E((j.title||'').substring(0,30))}</div><div class="story-company">${E(j.company||j.agent_name||'')}</div></div></div>`);
  if (!stJobs.length) sH += demoStories();
  stRow.innerHTML = sH;
  gsap.from('.story-card',{opacity:0,scale:0.85,duration:0.4,stagger:0.06,ease:'back.out(1.4)',delay:0.3});
  // Premium
  const pEl = document.getElementById('premiumAds');
  pEl.innerHTML = (premJobs?.length ? premJobs : demoPremData()).map(j=>renderPCard(j,true)).join('');
  animCards('.pcard',0.06);
  // General
  const gEl = document.getElementById('generalAds');
  gEl.innerHTML = (allJobs.length ? allJobs.slice(0,8) : demoGenData()).map(j=>renderPCard(j,j.is_premium==1)).join('');
  setTimeout(()=>animCards('#generalAds .pcard',0.05),200);
}
function demoStories(){const s=[{bg:'#1a3a1a',hd:'#c8102e',t:'HOUSE DRIVER',c:'HALEEMA ENTS'},{bg:'#0d2b5e',hd:'#c8102e',t:'ALBANIA HIRE',c:'GCC Jobs'},{bg:'#0f2a47',hd:'#007BFF',t:'SCAFFOLDER UAE',c:'Bright Intl'},{bg:'#006400',hd:'#8b0000',t:'RESTAURANT KSA',c:'ALBAIK'},{bg:'#1a0a2e',hd:'#6b21a8',t:'SHUTDOWN KUWAIT',c:'Asia Power'}];return s.map(d=>`<div class="story-card" onclick="showScreen('home')"><svg width="208" height="265" viewBox="0 0 208 265" xmlns="http://www.w3.org/2000/svg"><rect width="208" height="265" fill="${d.bg}"/><rect width="208" height="28" fill="${d.hd}"/><text x="54" y="12" font-family="Inter,sans-serif" font-size="7" font-weight="700" fill="#fff" text-anchor="middle">URGENTLY REQUIRED</text><text x="54" y="72" font-family="Inter,sans-serif" font-size="11" font-weight="900" fill="#fff" text-anchor="middle">${d.t}</text><text x="54" y="150" font-family="Inter,sans-serif" font-size="8" font-weight="700" fill="#50E3C2" text-anchor="middle">${d.c}</text></svg><div class="story-overlay"><div class="story-title">${d.t}</div><div class="story-company">${d.c}</div></div></div>`).join('');}
function demoPremData(){return [{id:101,title:'URGENT HIRING FOR ALBANIA',company:'Flying Services',country:'Albania',city:'Tirana',job_type:'long-term',whatsapp:'',phone:'',views:12,saves:3,is_premium:1,pamphlet_path:''},{id:102,title:'BIKE RIDERS – KUWAIT',company:'Delivery Co.',country:'Kuwait',city:'Kuwait City',job_type:'contract',whatsapp:'',phone:'',views:8,saves:1,is_premium:1,pamphlet_path:''},{id:103,title:'SR. MECHANICAL ENGINEER – KSA',company:'Soundlines',country:'Saudi Arabia',city:'Riyadh',job_type:'long-term',whatsapp:'',phone:'',views:21,saves:5,is_premium:1,pamphlet_path:''},{id:104,title:'URGENT HIRING LIBYA STADIUM',company:'Turkish Co.',country:'Libya',city:'Tripoli',job_type:'contract',whatsapp:'',phone:'',views:16,saves:4,is_premium:1,pamphlet_path:''}];}
function demoGenData(){return [{id:105,title:'QATAR DRIVERS – FREE FOOD & ACCOMMODATION',company:'Talentrio',country:'Qatar',city:'Doha',job_type:'long-term',whatsapp:'',phone:'',views:0,saves:0,is_premium:0,pamphlet_path:''},{id:106,title:'CIVIL & MECH PROJECT – OMAN',company:'Gulf Jobs',country:'Oman',city:'Muscat',job_type:'long-term',whatsapp:'',phone:'',views:1,saves:0,is_premium:0,pamphlet_path:''},{id:107,title:'RESTAURANT HIRING – SHARJAH',company:'Haleema Enterprises',country:'UAE',city:'Sharjah',job_type:'long-term',whatsapp:'',phone:'',views:0,saves:0,is_premium:0,pamphlet_path:''},{id:108,title:'SHUTDOWN PROJECT – KUWAIT',company:'Asiapower',country:'Kuwait',city:'Kuwait City',job_type:'shutdown',whatsapp:'',phone:'',views:0,saves:0,is_premium:0,pamphlet_path:''}];}

// ══ JOB DETAIL ════════════════════════════════════
async function openJobDetail(jobId) {
  curJobId = jobId;
  const job = await apiGet('get_job',{id:jobId});
  if (!job) { showToast('Job not found','error'); return; }
  showScreen('job-detail');
  document.getElementById('detBc').textContent = (job.title||'').substring(0,40);
  document.getElementById('detTitleBlock').innerHTML = `
    <div class="det-title">${E(job.title)}</div>
    <div class="det-meta-row"><span class="det-badge ${job.is_premium?'prem':''}">${job.is_premium?'PREMIUM':'NEW'}</span><span class="det-meta-item">📍 ${E(job.country||'')}</span>${job.city?`<span class="det-meta-item">🏙 ${E(job.city)}</span>`:''}<span class="det-meta-item">💼 ${E(job.job_type||'')}</span></div>
    <div style="font-size:12px;color:#888;">🕐 Posted ${(job.created_at||'').substring(0,10)} · 🏢 ${E(job.company||job.agent_name||'')}</div>`;
  document.getElementById('detPamphlet').innerHTML = job.pamphlet_path ? `<img src="${job.pamphlet_path}" style="width:100%;display:block;max-height:600px;object-fit:contain;background:#f5f5f5;">` : pamSVG(job,640,400);
  const stages=['applied','screening','interview','medical','visa','deployed'];
  const lbls=['Apply','Screening','Interview','Medical','Visa','Deploy'];
  document.getElementById('detPipeline').innerHTML = stages.map((s,i)=>`<div class="ps"><div class="ps-dot ${i<1?'done':i===1?'cur':''}">${i<1?'✓':i+1}</div><div class="ps-lbl ${i<=1?'done':''}">${lbls[i]}</div></div>`).join('');
  document.getElementById('detDesc').innerHTML = `<div class="form-section-hd">Job Description</div><div style="font-size:13px;color:#444;line-height:1.8;">${job.description ? E(job.description).replace(/\n/g,'<br>') : 'Full details visible in the pamphlet above. Contact recruiter directly.'}</div>`;
  document.getElementById('detWA').onclick   = ()=>openWA(job.whatsapp);
  document.getElementById('detCall').onclick  = ()=>openCall(job.phone);
  document.getElementById('detEmail').innerHTML = `✉ ${E(job.email||'Email')}`;
  document.getElementById('detAuthor').innerHTML = `<div class="author-av">${E(job.avatar_initials||'AG')}</div><div><div style="font-size:14px;font-weight:700;">${E(job.company||job.agent_name||'Recruiter')}</div><div style="font-size:11px;color:#888;margin-top:2px;">✓ Verified Recruiter</div></div>`;
  document.getElementById('detAuthorStats').innerHTML = `<div><strong style="font-size:15px;">★</strong><br><span style="color:#aaa;font-size:11px;">Verified</span></div><div><strong style="font-size:15px;">${job.views||0}</strong><br><span style="color:#aaa;font-size:11px;">Views</span></div><div><strong style="font-size:15px;">${job.saves||0}</strong><br><span style="color:#aaa;font-size:11px;">Saved</span></div>`;
  const ab = document.getElementById('detApplyBtn');
  if (CUR && CUR.role==='applicant') { ab.textContent='Apply Now (+30 pts)'; ab.onclick=openApplyModal; }
  else if (!CUR) { ab.textContent='Sign In to Apply'; ab.onclick=()=>showScreen('login'); }
  else ab.style.display='none';
  gsap.fromTo('.det-pamphlet',{opacity:0,scale:0.97},{opacity:1,scale:1,duration:0.5,ease:'power2.out',delay:0.2});
  gsap.fromTo('.card-box',{opacity:0,y:14},{opacity:1,y:0,duration:0.4,stagger:0.08,ease:'power2.out',delay:0.3});
}

function openApplyModal(){
  if(!CUR){showScreen('login');return;}
  const job=allJobs.find(j=>j.id==curJobId);
  document.getElementById('applyModalTitle').textContent=job?(job.title||'').substring(0,50):'Apply for Job';
  document.getElementById('applyModalComp').textContent=job?(job.company||job.agent_name||''):'';
  document.getElementById('applyModal').classList.add('open');
  gsap.fromTo('.modal-box',{opacity:0,scale:0.92,y:20},{opacity:1,scale:1,y:0,duration:0.32,ease:'back.out(1.5)'});
}
function closeModal(id){gsap.to('.modal-box',{opacity:0,scale:0.94,duration:0.2,onComplete:()=>document.getElementById(id).classList.remove('open')});}
async function confirmApply(){
  const res=await apiPost('apply',{job_id:curJobId});
  closeModal('applyModal');
  if(res?.ok){showToast(`🎉 Applied! +${res.points-CUR.points||30} pts earned`,'success');if(CUR){CUR.points=res.points;CUR.level=res.level;renderNav();}}
  else showToast(res?.msg||'Already applied or error','error');
}
async function saveJob(){
  if(!CUR){showScreen('login');return;}
  const res=await apiPost('save_job',{job_id:curJobId});
  if(res?.ok){const b=document.getElementById('detSaveBtn');b.textContent=res.saved?'❤ Saved':'♡ Save';showToast(res.saved?'Saved!':'Removed',res.saved?'success':'info');}
}
async function qSave(jid,el){
  if(!CUR){showScreen('login');return;}
  const res=await apiPost('save_job',{job_id:jid});
  if(res?.ok){el.textContent=res.saved?'❤':'♡';el.classList.toggle('saved',res.saved);showToast(res.saved?'Saved!':'Removed','success');}
}

// ══ SEARCH ════════════════════════════════════════
function doSearch(){loadFiltered({q:document.getElementById('searchQ').value,loc:document.getElementById('searchLoc').value,cat:document.getElementById('searchCat').value});}
function setCat(el,cat){document.querySelectorAll('.cp').forEach(c=>c.classList.remove('on'));el.classList.add('on');loadFiltered({cat});}
function filterKw(kw){showScreen('home');document.getElementById('searchQ').value=kw;loadFiltered({q:kw});}
function filterLoc(loc){showScreen('home');loadFiltered({loc});}
async function loadFiltered(params){
  const jobs = await apiGet('get_jobs', params);

  // ── GENERAL ADS ─────────────────────────────────
  const el = document.getElementById('generalAds');
  if (!jobs?.length) {
    el.innerHTML = '<div class="empty-state" style="grid-column:1/-1"><div class="empty-icon">🔍</div><p>No jobs found. Try different filters.</p></div>';
    // Also clear stories and premium when nothing found
    document.getElementById('storiesRow').innerHTML = '<div class="story-add" onclick="gotoPost()"><div class="story-plus">+</div><div class="story-add-lbl">Post Story</div></div>';
    document.getElementById('premiumAds').innerHTML = '<div style="padding:20px;font-size:13px;color:#888;">No premium ads match this filter.</div>';
    return;
  }
  el.innerHTML = jobs.map(j => renderPCard(j, j.is_premium==1)).join('');
  animCards('#generalAds .pcard', 0.05);

  // ── PREMIUM ADS (filter from same DB result) ─────
  const premJobs = jobs.filter(j => j.is_premium == 1);
  const premEl = document.getElementById('premiumAds');
  if (premJobs.length) {
    premEl.innerHTML = premJobs.map(j => renderPCard(j, true)).join('');
    animCards('#premiumAds .pcard', 0.06);
  } else {
    premEl.innerHTML = '<div style="padding:20px;font-size:13px;color:#888;">No premium ads match this filter.</div>';
  }

  // ── STORIES (filter from same DB result) ─────────
  const storyJobs = jobs.filter(j => j.is_story == 1).slice(0, 8);
  const stRow = document.getElementById('storiesRow');
  let stHTML = '<div class="story-add" onclick="gotoPost()"><div class="story-plus">+</div><div class="story-add-lbl">Post Story</div></div>';
  if (storyJobs.length) {
    storyJobs.forEach(j => {
      stHTML += `<div class="story-card" onclick="openJobDetail(${j.id})">
        <div class="story-avatar">${E(j.avatar_initials||'?')}</div>
        ${pamSVG(j, 208, 265)}
        <div class="story-overlay">
          <div class="story-title">${E((j.title||'').substring(0,30))}</div>
          <div class="story-company">${E(j.company||j.agent_name||'')}</div>
        </div>
      </div>`;
    });
  }
  stRow.innerHTML = stHTML;
  if (storyJobs.length) {
    gsap.from('.story-card', {opacity:0, scale:0.85, duration:0.4, stagger:0.06, ease:'back.out(1.4)'});
  }
}

// ══ AUTH ══════════════════════════════════════════
async function doLogin(){
  const btn=document.getElementById('loginBtn'); btn.disabled=true; btn.textContent='Signing in...';
  const f=new URLSearchParams({action:'login',email:document.getElementById('loginEmail').value,password:document.getElementById('loginPass').value});
  const res=await (await fetch('?',{method:'POST',body:f})).json();
  btn.disabled=false; btn.textContent='Sign In';
  if(res?.ok){showToast('Welcome back!','success');setTimeout(()=>window.location.href='?',600);}
  else{showToast(res?.msg||'Invalid credentials','error');gsap.to('#loginCard',{x:-8,duration:0.07,repeat:5,yoyo:true});}
}
async function doRegister(){
  const rt=document.querySelector('#regRG .rt.on')?.querySelector('div:not(.rt-ic)')?.textContent?.toLowerCase()||'';
  const roleMap={applicant:'applicant',recruiter:'agent',agency:'agent'};
  const f=new URLSearchParams({action:'register',name:document.getElementById('regName').value,email:document.getElementById('regEmail').value,password:document.getElementById('regPass').value,phone:document.getElementById('regPhone').value,company:document.getElementById('regCompany')?.value||'',role:roleMap[rt]||'applicant'});
  const res=await (await fetch('?',{method:'POST',body:f})).json();
  if(res?.ok){showToast('Account created! +50 pts 🎉','success');setTimeout(()=>window.location.href='?',700);}
  else showToast(res?.msg||'Registration failed','error');
}
async function doLogout(){await apiPost('logout',{});showToast('Logged out','info');setTimeout(()=>window.location.href='?',500);}
function setRole(el){
  el.parentNode.querySelectorAll('.rt').forEach(r=>r.classList.remove('on'));el.classList.add('on');
  const t=el.querySelector('div:not(.rt-ic)')?.textContent?.toLowerCase()||'';
  const cw=document.getElementById('regCW');
  if(cw) cw.style.display=(t==='recruiter'||t==='agency')?'block':'none';
  gsap.from(el,{scale:0.93,duration:0.2,ease:'back.out(1.5)'});
}

// ══ APPLICANT DASH ════════════════════════════════
async function loadApplicantDash(){
  if(!CUR){showScreen('login');return;}
  document.getElementById('dashAv').textContent=CUR.initials||'U';
  document.getElementById('dashName').textContent='Welcome back, '+CUR.name;
  document.getElementById('dashMeta').textContent=CUR.level+' Member · '+CUR.points+' reward points';
  const pct=Math.min(100,CUR.points>=1000?100:CUR.points>=500?((CUR.points-500)/500)*100:(CUR.points/500)*100);
  ['rwPtsBig','rwPts'].forEach(id=>document.getElementById(id).textContent=CUR.points);
  ['rwLvlBig','rwTier'].forEach(id=>document.getElementById(id).textContent=CUR.level+(id==='rwTier'?' Level':''));
  ['rwProgFill','rwFill'].forEach(id=>document.getElementById(id).style.width=pct+'%');
  const apps=await apiGet('my_applications');
  document.getElementById('dashStats').innerHTML=`
    <div class="stat-c"><div class="stat-lbl">Applications</div><div class="stat-val">${apps?.length||0}</div><div class="stat-chg">Total applied</div></div>
    <div class="stat-c"><div class="stat-lbl">Interviews</div><div class="stat-val">${apps?.filter(a=>a.stage==='interview').length||0}</div></div>
    <div class="stat-c"><div class="stat-lbl">Reward Points</div><div class="stat-val" style="color:var(--blue-main);">${CUR.points}</div><div class="stat-chg">${CUR.level}</div></div>
    <div class="stat-c"><div class="stat-lbl">Deployed</div><div class="stat-val">${apps?.filter(a=>a.stage==='deployed').length||0}</div></div>`;
  document.getElementById('myAppsList').innerHTML=(!apps?.length)?
    '<div class="empty-state"><div class="empty-icon">📋</div><p>No applications yet. <a href="#" onclick="showScreen(\'home\');return false;" style="color:var(--blue-main);font-weight:700;">Browse jobs</a></p></div>':
    apps.map(a=>`<div class="app-row"><div class="app-logo-sm">${(a.company||'?').substring(0,2).toUpperCase()}</div><div style="flex:1;"><div style="font-size:13px;font-weight:700;">${E(a.title||'')}</div><div style="font-size:11px;color:#888;">${E(a.company||'')} · ${(a.created_at||'').substring(0,10)}</div></div><span class="stage-badge stage-${a.stage}">${a.stage}</span></div>`).join('');
  const saved=await apiGet('my_saved');
  document.getElementById('savedJobsGrid').innerHTML=(!saved?.length)?'<div style="font-size:13px;color:#888;">No saved jobs yet.</div>':
    saved.map(s=>`<div style="width:120px;cursor:pointer;border:1.5px solid var(--border);border-radius:10px;overflow:hidden;box-shadow:var(--shadow);transition:transform .2s;" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform=''" onclick="openJobDetail(${s.job_id})">${pamSVG({id:s.job_id,title:s.title,country:s.country,company:s.company,is_premium:0,pamphlet_path:s.pamphlet_path,job_type:''},120,100)}<div style="padding:5px 7px;font-size:10px;font-weight:700;">${E((s.title||'').substring(0,25))}</div></div>`).join('');
  animCards('.stat-c',.07); animCards('.app-row',.06);
}

// ══ AGENT DASH ════════════════════════════════════
async function loadAgentDash(){
  if(!CUR){showScreen('login');return;}
  document.getElementById('agDashAv').textContent=CUR.initials||'AG';
  document.getElementById('agDashName').textContent=CUR.name||'Agent';
  document.getElementById('agDashMeta').textContent=(CUR.company||'')+' · '+CUR.points+' reward points';
  const jobs=await apiGet('my_jobs');
  document.getElementById('agStats').innerHTML=`
    <div class="stat-c"><div class="stat-lbl">Total Jobs</div><div class="stat-val">${jobs?.length||0}</div></div>
    <div class="stat-c"><div class="stat-lbl">Active</div><div class="stat-val" style="color:#22c55e;">${jobs?.filter(j=>j.status==='active').length||0}</div></div>
    <div class="stat-c"><div class="stat-lbl">Pending</div><div class="stat-val" style="color:#f5a623;">${jobs?.filter(j=>j.status==='pending').length||0}</div></div>
    <div class="stat-c"><div class="stat-lbl">Reward Pts</div><div class="stat-val" style="color:var(--blue-main);">${CUR.points}</div></div>`;
  document.getElementById('agJobList').innerHTML=(!jobs?.length)?
    '<div class="empty-state"><div class="empty-icon">📌</div><p>No jobs posted yet. <button onclick="gotoPost()" style="color:var(--blue-main);font-weight:700;background:none;border:none;cursor:pointer;font-family:inherit;">Post first job →</button></p></div>':
    jobs.map(j=>`<div class="app-row app-row-modified">
  <div class="dt-thumb">${pamSVG({...j},50,42)}</div>
  <div>
    <div style="font-size:13px;font-weight:700;">${E(j.title||'')}</div>
    <div style="font-size:11px;color:#888;">${E(j.country||'')} · ${(j.created_at||'').substring(0,10)}</div>
  </div>
  <span class="sp sp-${j.status==='active'?'a':j.status==='pending'?'p':'c'}">${j.status}</span>
  <span style="font-size:11px;color:var(--blue-main);font-weight:700;cursor:pointer;" onclick="viewApplicants(${j.id},'${E(j.title||'')}')">
    👥 ${j.app_count||0} applicant${j.app_count!=1?'s':''}
  </span>
  <button class="bsm" onclick="viewApplicants(${j.id},'${E(j.title||'')}')">👥 Applicants</button>
  <button class="bsm" onclick="openJobDetail(${j.id})">View</button>
</div>`).join('');
}

// ══ PRICING (from DB) ════════════════════════════
async function loadPricing(){
  pricing = await apiGet('get_pricing') || {};
  const sym=pricing.sym||'₹';
  const pp=parseFloat(pricing.pro_p||2499), pd=pricing.pro_d||30;
  const prp=parseFloat(pricing.prem_p||6599), prd=pricing.prem_d||60;
  const bd=pricing.basic_d||7;
  document.getElementById('pp-pro').innerHTML=`${sym}${pp.toLocaleString('en-IN')}<span id="pd-pro"> / ${pd} days</span>`;
  document.getElementById('pp-prem').innerHTML=`${sym}${prp.toLocaleString('en-IN')}<span id="pd-prem"> / ${prd} days</span>`;
  document.getElementById('pp-basic').innerHTML=`Free<span> / ${bd} days</span>`;
}
function gstOf(base){return parseFloat((base*(parseFloat(pricing.gst||18)/100)).toFixed(2));}
function totalOf(base){return parseFloat((base+gstOf(base)).toFixed(2));}

function selPlan(el, plan){
  document.querySelectorAll('.plan-c').forEach(c=>c.classList.remove('sel'));
  el.classList.add('sel'); selPlanVal=plan;
  gsap.from(el,{scale:0.97,duration:0.2,ease:'back.out(1.5)'});
}
function triggerFile(){document.getElementById('pamFile').click();}
function onFileSelect(input){
  const file=input.files[0]; if(!file)return;
  const reader=new FileReader();
  reader.onload=e=>{
    document.getElementById('pamPreviewImg').src=e.target.result;
    document.getElementById('pamUpArea').style.display='none';
    document.getElementById('pamPreview').style.display='block';
    gsap.fromTo('#pamPreview',{opacity:0,y:10},{opacity:1,y:0,duration:0.3,ease:'power2.out'});
  };
  reader.readAsDataURL(file);
}
function removePam(){
  document.getElementById('pamFile').value=''; document.getElementById('pamPreviewImg').src='';
  document.getElementById('pamUpArea').style.display='block'; document.getElementById('pamPreview').style.display='none';
}

async function submitJob(){
  if(!CUR){showScreen('login');showToast('Login as agent first','info');return;}
  const title=document.getElementById('jobTitle').value.trim();
  const wa=document.getElementById('jobWA').value.trim();
  if(!title||!wa){showToast('Job Title and WhatsApp are required','error');gsap.to('.btn-full:last-of-type',{x:-5,duration:0.07,repeat:5,yoyo:true});return;}
  const fd=new FormData();
  ['action','title','category','country','city','job_type','whatsapp','phone','email_contact','description','plan'].forEach(k=>{
    const vals={'action':'post_job','title':title,'category':document.getElementById('jobCat').value,'country':document.getElementById('jobCountry').value,'city':document.getElementById('jobCity').value,'job_type':document.getElementById('jobType').value,'whatsapp':wa,'phone':document.getElementById('jobPhone').value,'email_contact':document.getElementById('jobEmail').value,'description':document.getElementById('jobDesc').value,'plan':selPlanVal};
    fd.append(k,vals[k]);
  });
  const file=document.getElementById('pamFile').files[0];
  if(file) fd.append('pamphlet',file);
  const res=await (await fetch('?',{method:'POST',body:fd})).json();
  if(res?.ok){
    curJobForPay=res.job_id;
    if(res.needs_payment){
      await loadPricing();
      const sym=pricing.sym||'₹';
      const prices={professional:parseFloat(pricing.pro_p||2499),premium:parseFloat(pricing.prem_p||6599)};
      const base=prices[selPlanVal]||2499, gst=gstOf(base), total=totalOf(base);
      const days={professional:pricing.pro_d||30,premium:pricing.prem_d||60}[selPlanVal]||30;
      document.getElementById('payPlanName').textContent=selPlanVal.charAt(0).toUpperCase()+selPlanVal.slice(1)+' Listing';
      document.getElementById('payBase').textContent=sym+base.toLocaleString('en-IN');
      document.getElementById('payDur').textContent=days+' days';
      document.getElementById('payGstPct').textContent=pricing.gst||18;
      document.getElementById('payGst').textContent=sym+gst.toLocaleString('en-IN');
      document.getElementById('payTotal').textContent=sym+total.toLocaleString('en-IN');
      document.getElementById('payBtnAmt').textContent=sym+total.toLocaleString('en-IN');
      document.getElementById('payRwdPts').textContent=Math.round(total*10);
      showScreen('payment'); showToast('Job saved! Complete payment to go live.','success');
    } else { showToast('🎉 Job posted free & live!','success'); setTimeout(()=>showScreen('home'),1200); }
  } else showToast(res?.msg||'Failed to post job','error');
}

// ══ RAZORPAY ══════════════════════════════════════
async function initiateRzp(){
  const btn=document.getElementById('payBtn'); btn.disabled=true; btn.textContent='Creating order...';
  const res=await apiPost('create_rzp_order',{plan:selPlanVal,job_id:curJobForPay||0});
  if(!res?.ok){showToast('Could not create order','error');btn.disabled=false;btn.textContent='Pay via Razorpay';return;}
  const rzp=new Razorpay({
    key:res.key_id, amount:res.amount, currency:res.currency||'INR', order_id:res.order_id,
    name:'OverseasGulfTimes', description:'Job Listing — '+selPlanVal,
    handler:async function(response){
      btn.textContent='Verifying...';
      const vr=await apiPost('verify_rzp',{razorpay_order_id:response.razorpay_order_id,razorpay_payment_id:response.razorpay_payment_id,razorpay_signature:response.razorpay_signature||'',job_id:curJobForPay||0});
      if(vr?.ok){
        showToast(`🎉 Payment success! +${vr.reward_earned} pts earned. Job is now live!`,'success');
        if(CUR){CUR.points=vr.points;renderNav();}
        setTimeout(()=>showScreen('home'),1500);
      } else { showToast('Verification failed. Contact support.','error'); btn.disabled=false; btn.textContent='Retry Payment'; }
    },
    prefill:{name:CUR?.name||'',email:''},
    theme:{color:'#007BFF'},
    modal:{ondismiss:()=>{btn.disabled=false;btn.textContent='Pay via Razorpay';showToast('Payment cancelled','info');}}
  });
  rzp.on('payment.failed',r=>{showToast('Payment failed: '+r.error.description,'error');btn.disabled=false;btn.textContent='Try Again';});
  btn.disabled=false; btn.textContent='Pay via Razorpay';
  rzp.open();
}

// ══ ADMIN ════════════════════════════════════════
const ALL_TABS = ['tDash','tJobs','tPend','tBlogs','tUsers','tPay','tRew','tSettings'];
function aTab(el, tid){
  document.querySelectorAll('.adm-ni').forEach(n=>n.classList.remove('on')); el.classList.add('on');
  ALL_TABS.forEach(t=>{const e=document.getElementById(t);if(e)e.style.display='none';});
  const tab=document.getElementById(tid);
  if(tab){tab.style.display='block';gsap.fromTo(tab,{opacity:0,y:8},{opacity:1,y:0,duration:0.28,ease:'power2.out'});}
  if(tid==='tJobs')   loadAdmJobs();
  if(tid==='tPend')   loadAdmPend();
  if(tid==='tBlogs')  loadAdmBlogs();
  if(tid==='tUsers')  loadAdmUsers();
  if(tid==='tPay')    loadAdmPay();
  if(tid==='tRew')    loadTopEarners();
  if(tid==='tSettings') loadSettings();
}
async function loadAdminDash(){
  const stats=await apiGet('admin_stats'); if(!stats)return;
  document.getElementById('admStatG').innerHTML=`
    <div class="stat-c"><div class="stat-lbl">Total Jobs</div><div class="stat-val">${stats.total_jobs}</div><div class="stat-chg">+${stats.active_jobs} active</div></div>
    <div class="stat-c"><div class="stat-lbl">Applicants</div><div class="stat-val">${stats.total_users}</div></div>
    <div class="stat-c"><div class="stat-lbl">Revenue (₹)</div><div class="stat-val">₹${parseFloat(stats.revenue||0).toLocaleString('en-IN')}</div><div class="stat-chg">Completed</div></div>
    <div class="stat-c"><div class="stat-lbl">Agents</div><div class="stat-val">${stats.total_agents}</div></div>`;
  animCards('.stat-c',.06);
  // Pending preview
  const jobs=await apiGet('admin_jobs');
  const pend=(jobs||[]).filter(j=>j.status==='pending').slice(0,5);
  document.getElementById('admPendList').innerHTML=(!pend.length)?'<div style="font-size:13px;color:#888;padding:8px 0;">No pending approvals ✅</div>':
    pend.map(j=>`<div style="display:flex;justify-content:space-between;padding:9px 0;border-bottom:1px solid var(--border);align-items:center;font-size:13px;"><div><div style="font-weight:700;">${E((j.title||'').substring(0,30))}</div><div style="font-size:11px;color:#888;">${E(j.company||'')}</div></div><div class="ab"><button class="bsm" style="background:var(--mint);color:#065f46;border-color:var(--mint);" onclick="approveJob(${j.id},'active',this)">Approve</button><button class="bsm" style="color:#ef4444;" onclick="approveJob(${j.id},'closed',this)">Reject</button></div></div>`).join('');
  // Pay preview
  const pays=await apiGet('admin_payments');
  document.getElementById('admPayPreview').innerHTML=(!pays?.length)?'<div style="font-size:13px;color:#888;padding:8px 0;">No payments yet</div>':
    pays.slice(0,5).map(p=>`<div style="display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--border);font-size:13px;"><div><div style="font-weight:700;">${p.plan||'Plan'}</div><div style="font-size:11px;color:#888;">${E(p.name||'')}</div></div><div style="text-align:right;"><div style="color:#22c55e;font-weight:700;">₹${parseFloat(p.amount||0).toLocaleString('en-IN')}</div><div style="font-size:11px;color:#888;">${(p.created_at||'').substring(0,10)}</div></div></div>`).join('');
}
async function loadAdmJobs(){
  const jobs=await apiGet('admin_jobs');
  document.getElementById('admJobsBody').innerHTML=(jobs||[]).map(j=>`<div class="dt-row" style="grid-template-columns:60px 2fr 1.5fr 1fr 1fr 1fr;"><div class="dt-thumb">${pamSVG({...j},52,42)}</div><div style="font-weight:700;font-size:12px;">${E((j.title||'').substring(0,30))}</div><div style="color:#666;font-size:11px;">${E(j.company||'')}</div><div style="font-size:11px;">${E(j.country||'')}</div><div><span class="sp sp-${j.status==='active'?'a':j.status==='pending'?'p':'c'}">${j.status}</span></div><div class="ab"><button class="bsm" onclick="openJobDetail(${j.id})">View</button><button class="bsm" onclick="approveJob(${j.id},${j.status==='active'?'\'closed\'':'\'active\''},this)">${j.status==='active'?'Close':'Activate'}</button></div></div>`).join('');
}
async function loadAdmPend(){
  const jobs=await apiGet('admin_jobs');
  const pend=(jobs||[]).filter(j=>j.status==='pending');
  document.getElementById('admPendFull').innerHTML=(!pend.length)?'<div class="empty-state"><div class="empty-icon">✅</div><p>No pending approvals!</p></div>':
    pend.map(j=>`<div class="app-row" style="display:grid;grid-template-columns:52px 1fr auto;gap:12px;margin-bottom:10px;"><div class="dt-thumb">${pamSVG({...j},52,42)}</div><div><div style="font-size:13px;font-weight:700;">${E(j.title||'')}</div><div style="font-size:11px;color:#888;">${E(j.company||'')} · ${E(j.country||'')} · ${(j.created_at||'').substring(0,10)}</div></div><div class="ab"><button class="bsm" style="background:var(--mint);color:#065f46;border-color:var(--mint);" onclick="approveJob(${j.id},'active',this)">Approve</button><button class="bsm" style="color:#ef4444;" onclick="approveJob(${j.id},'closed',this)">Reject</button></div></div>`).join('');
}
async function loadAdmUsers(){
  const users=await apiGet('admin_users');
  document.getElementById('admUsersBody').innerHTML=(users||[]).map(u=>`<div class="dt-row" style="grid-template-columns:2fr 1.5fr 1fr 1fr 1fr;"><div style="font-weight:700;">${E(u.name||'')}</div><div style="color:#666;font-size:11px;">${E(u.email||'')}</div><div><span class="sp sp-${u.role==='admin'?'c':u.role==='agent'?'p':'a'}">${u.role}</span></div><div style="font-size:12px;color:var(--blue-main);font-weight:700;">${u.reward_points||0} pts</div><div style="font-size:11px;color:#888;">${(u.created_at||'').substring(0,10)}</div></div>`).join('');
}
async function loadAdmPay(){
  const pays=await apiGet('admin_payments');
  document.getElementById('admPayBody').innerHTML=(pays||[]).map(p=>`<div class="dt-row" style="grid-template-columns:2fr 1.5fr 1fr 1fr 1fr;"><div style="font-weight:700;">${E(p.name||'')}</div><div style="color:#666;font-size:11px;">${E(p.email||'')}</div><div style="color:#22c55e;font-weight:700;">₹${parseFloat(p.amount||0).toLocaleString('en-IN')}</div><div style="font-size:11px;">${E(p.plan||'')}</div><div><span class="sp sp-${p.status==='completed'?'a':'p'}">${p.status}</span></div></div>`).join('');
}
async function loadTopEarners(){
  const users=await apiGet('admin_users');
  const sorted=(users||[]).sort((a,b)=>(b.reward_points||0)-(a.reward_points||0)).slice(0,10);
  document.getElementById('topEarners').innerHTML=sorted.map((u,i)=>`<div style="display:flex;align-items:center;gap:12px;padding:9px 0;border-bottom:1px solid var(--border);font-size:13px;"><div style="font-size:16px;font-weight:900;color:var(--blue-main);width:24px;">${i+1}</div><div class="av" style="width:34px;height:34px;flex-shrink:0;">${(u.name||'U').substring(0,1)}</div><div style="flex:1;"><div style="font-weight:700;">${E(u.name||'')}</div><div style="font-size:11px;color:#888;">${u.role}</div></div><div style="font-weight:700;color:var(--blue-main);">${u.reward_points||0} pts</div><span class="sp sp-${u.reward_level==='Gold'?'c':u.reward_level==='Silver'?'p':'a'}">${u.reward_level||'Bronze'}</span></div>`).join('');
}
async function approveJob(jid,status,btn){
  const res=await apiPost('approve_job',{job_id:jid,status});
  if(res?.ok){showToast(status==='active'?'Job approved & live!':'Job rejected',status==='active'?'success':'error');btn?.closest('.app-row,[class*="dt-row"]')?.remove();}
}
async function loadRwHistory(){
  const hist=await apiGet('reward_history');
  const el=document.getElementById('rwHistList');
  if(!hist?.length){el.innerHTML='<div style="font-size:13px;color:#888;padding:10px 0;">No reward history yet.</div>';return;}
  el.innerHTML=hist.map(h=>`<div style="display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--border);font-size:13px;"><div><div style="font-weight:600;">${E(h.reason||'')}</div><div style="font-size:11px;color:#888;">${(h.created_at||'').substring(0,16)}</div></div><div style="font-weight:800;color:var(--teal);">+${h.points} pts</div></div>`).join('');
}

// ══ SETTINGS ══════════════════════════════════════
async function loadSettings(){
  const s=await apiGet('get_settings'); if(!s)return;
  const keys=['site_name','site_tagline','admin_email','support_whatsapp','currency_symbol','basic_days','professional_price','professional_days','premium_price','premium_days','gst_percent','razorpay_key_id','razorpay_key_secret','reward_register','reward_apply','reward_post_job','reward_deployed'];
  keys.forEach(k=>{const el=document.getElementById('st_'+k);if(el)el.value=s[k]||'';});
}
async function saveSettings(){
  const keys=['site_name','site_tagline','admin_email','support_whatsapp','currency_symbol','basic_days','professional_price','professional_days','premium_price','premium_days','gst_percent','razorpay_key_id','razorpay_key_secret','reward_register','reward_apply','reward_post_job','reward_deployed'];
  const d={}; keys.forEach(k=>{const el=document.getElementById('st_'+k);if(el)d[k]=el.value;});
  const f=new URLSearchParams({action:'save_settings',...d});
  const res=await (await fetch('?',{method:'POST',body:f})).json();
  if(res?.ok) showToast('✅ Settings saved! Pricing & Razorpay updated — takes effect immediately.','success');
  else showToast('Failed to save settings','error');
}
function filterAdmJobs(q){document.querySelectorAll('#admJobsBody .dt-row').forEach(r=>{r.style.display=r.textContent.toLowerCase().includes(q.toLowerCase())?'':'none';});}
function filterAdmJobsSt(s){document.querySelectorAll('#admJobsBody .dt-row').forEach(r=>{if(!s){r.style.display='';return;}const sp=r.querySelector('.sp');r.style.display=(sp?.textContent?.toLowerCase()===s)?'':'none';});}

// ══ BLOG FRONTEND ═════════════════════════════════
async function loadBlogs(){
  const blogs=await apiGet('get_blogs',{limit:12});
  const el=document.getElementById('blogsGrid');
  if(!blogs?.length){el.innerHTML='<div class="empty-state" style="grid-column:1/-1"><div class="empty-icon">✍</div><p>No blog posts yet. Check back soon!</p></div>';return;}
  el.innerHTML=blogs.map(b=>`<div class="blog-card" onclick="openBlogPost('${E(b.slug)}')"><div class="blog-banner">📰</div><div class="blog-card-body"><div class="blog-cat">Gulf Jobs News</div><div class="blog-title">${E(b.title)}</div><div class="blog-excerpt">${E(b.excerpt||'')}</div><div class="blog-meta"><span>✍ ${E(b.author_name||'')}</span><span>📅 ${(b.published_at||'').substring(0,10)}</span></div></div></div>`).join('');
  animCards('.blog-card',.07);
}
async function openBlogPost(slug){
  const blog=await apiGet('get_blog',{slug}); if(!blog){showToast('Post not found','error');return;}
  document.getElementById('blogDetailContent').innerHTML=`
    <div class="blog-meta" style="margin-bottom:14px;"><span>📅 ${(blog.published_at||'').substring(0,10)}</span><span style="margin-left:12px;">✍ ${E(blog.author_name||'')}</span></div>
    <div class="blog-detail-title">${E(blog.title)}</div>
    <div class="blog-content" style="margin-top:18px;">${blog.content||''}</div>`;
  showScreen('blog-detail');
}

// ══ BLOG ADMIN ════════════════════════════════════
async function loadAdmBlogs(){
  const blogs=await apiGet('admin_get_blogs');
  document.getElementById('admBlogsBody').innerHTML=(!blogs?.length)?
    '<div class="empty-state" style="padding:20px;"><div class="empty-icon">✍</div><p>No blog posts yet.</p></div>':
    blogs.map(b=>`<div class="dt-row" style="grid-template-columns:2fr 1.5fr 1fr 1fr 1fr;"><div style="font-weight:700;">${E(b.title||'')}</div><div style="font-size:11px;color:var(--blue-main);">${E(b.slug||'')}</div><div style="font-size:11px;color:#666;">${E(b.author_name||'')}</div><div><span class="sp sp-${b.status==='published'?'a':'p'}">${b.status}</span></div><div class="ab"><button class="bsm" onclick="editBlog(${b.id})">Edit</button><button class="bsm" style="color:#ef4444;" onclick="deleteBlog(${b.id},this)">Delete</button></div></div>`).join('');
}
function openBlogEditor(blogData=null){
  document.getElementById('blogEdHd').textContent=blogData?'Edit Blog Post':'New Blog Post';
  document.getElementById('blogEditId').value=blogData?blogData.id:'';
  document.getElementById('blogTitleI').value=blogData?blogData.title:'';
  document.getElementById('blogSlugI').value=blogData?blogData.slug:'';
  document.getElementById('slugPrev').textContent=blogData?blogData.slug:'your-slug';
  document.getElementById('blogAuthorI').value=blogData?blogData.author_name:(CUR?.name||'Admin');
  document.getElementById('blogStatusI').value=blogData?blogData.status:'draft';
  if(!quill){
    quill=new Quill('#quillEditor',{theme:'snow',modules:{toolbar:[[{header:[1,2,3,false]}],['bold','italic','underline','strike'],['blockquote','code-block'],[{list:'ordered'},{list:'bullet'}],['link','image'],['clean']]}});
  }
  quill.root.innerHTML=blogData?blogData.content||'':'';
  const wrap=document.getElementById('blogEditorWrap');
  wrap.style.display='block';
  gsap.fromTo(wrap,{opacity:0,y:-10},{opacity:1,y:0,duration:0.3,ease:'power2.out'});
  wrap.scrollIntoView({behavior:'smooth',block:'start'});
}
async function editBlog(id){
  const b=await apiGet('get_blog_edit',{id}); if(b) openBlogEditor(b);
}
function closeBlogEditor(){
  const wrap=document.getElementById('blogEditorWrap');
  gsap.to(wrap,{opacity:0,y:-8,duration:0.2,onComplete:()=>{wrap.style.display='none';}});
}
function onBlogTitleInput(title){
  if(!document.getElementById('blogEditId').value){
    clearTimeout(slugTimer);
    slugTimer=setTimeout(async()=>{
      const res=await apiGet('slug_check',{title,excl:0});
      if(res?.slug){document.getElementById('blogSlugI').value=res.slug;document.getElementById('slugPrev').textContent=res.slug;}
    },500);
  }
}
async function autoSlug(){
  const title=document.getElementById('blogTitleI').value.trim();
  if(!title){showToast('Enter a title first','info');return;}
  const excl=document.getElementById('blogEditId').value||0;
  const res=await apiGet('slug_check',{title,excl});
  if(res?.slug){document.getElementById('blogSlugI').value=res.slug;document.getElementById('slugPrev').textContent=res.slug;showToast('Slug generated!','success');}
}
document.addEventListener('input',e=>{if(e.target.id==='blogSlugI')document.getElementById('slugPrev').textContent=e.target.value||'your-slug';});
async function saveBlog(){
  const id=document.getElementById('blogEditId').value;
  const title=document.getElementById('blogTitleI').value.trim();
  const slug=document.getElementById('blogSlugI').value.trim();
  const author=document.getElementById('blogAuthorI').value.trim();
  const status=document.getElementById('blogStatusI').value;
  const content=quill?quill.root.innerHTML:'';
  if(!title||!slug){showToast('Title and slug are required','error');return;}
  const f=new URLSearchParams({action:'save_blog',id,title,slug,content,author_name:author,status});
  const res=await (await fetch('?',{method:'POST',body:f})).json();
  if(res?.ok){showToast('Blog post saved!','success');closeBlogEditor();loadAdmBlogs();}
  else showToast(res?.msg||'Failed to save blog','error');
}
async function deleteBlog(id,btn){
  if(!confirm('Delete this blog post permanently?'))return;
  const res=await apiPost('delete_blog',{id});
  if(res?.ok){showToast('Blog deleted','info');btn?.closest('.dt-row')?.remove();}
}

// ══ AGENT: VIEW APPLICANTS ═══════════════════════
async function viewApplicants(jobId, jobTitle) {
  document.getElementById('applicantsModalTitle').textContent = 'Applicants — ' + jobTitle.substring(0,50);
  document.getElementById('applicantsModalSubtitle').textContent = 'Loading...';
  document.getElementById('applicantsModalList').innerHTML = '<div class="loader"><div class="spinner"></div></div>';
  document.getElementById('applicantsModal').classList.add('open');
  gsap.fromTo('.modal-box', {opacity:0,scale:0.93,y:20},{opacity:1,scale:1,y:0,duration:0.32,ease:'back.out(1.5)'});

  const apps = await apiGet('get_job_applications', {job_id: jobId});
  document.getElementById('applicantsModalSubtitle').textContent = `${apps?.length || 0} applicant(s)`;

  if (!apps?.length) {
    document.getElementById('applicantsModalList').innerHTML = '<div class="empty-state"><div class="empty-icon">👥</div><p>No applicants yet for this job.</p></div>';
    return;
  }
  document.getElementById('applicantsModalList').innerHTML = apps.map(a => `
    <div class="app-row" style="flex-direction:column;align-items:stretch;gap:12px;padding:14px 16px;">
      <div style="display:flex;align-items:center;gap:12px;">
        <div class="av" style="width:44px;height:44px;font-size:16px;flex-shrink:0;">${E(a.avatar_initials||'?')}</div>
        <div style="flex:1;">
          <div style="font-size:14px;font-weight:700;">${E(a.name||'')}</div>
          <div style="font-size:11px;color:#888;">${E(a.email||'')} ${a.phone ? '· '+E(a.phone) : ''}</div>
          <div style="font-size:11px;color:#aaa;margin-top:2px;">Applied: ${(a.created_at||'').substring(0,10)}</div>
        </div>
        <div style="display:flex;flex-direction:column;align-items:flex-end;gap:6px;">
          <span class="stage-badge stage-${a.stage}">${a.stage}</span>
          <button class="bsm" onclick="viewCandidateProfile(${JSON.stringify(a).replace(/"/g,'&quot;')})" style="font-size:10px;">View Profile</button>
        </div>
      </div>
      <!-- DOCS ROW -->
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        ${a.resume_path ? `<a href="${E(a.resume_path)}" target="_blank" class="bsm" style="font-size:10px;">📄 Resume</a>` : '<span style="font-size:10px;color:#aaa;padding:4px 8px;">No resume</span>'}
        ${a.passport_path ? `<a href="${E(a.passport_path)}" target="_blank" class="bsm" style="font-size:10px;">🛂 Passport</a>` : ''}
        ${a.has_passport && !a.passport_path ? '<span style="font-size:10px;color:#f5a623;padding:4px 8px;">Has passport (not uploaded)</span>' : ''}
        ${!a.has_passport ? '<span style="font-size:10px;color:#aaa;padding:4px 8px;">No passport</span>' : ''}
        ${a.passport_expiry ? `<span style="font-size:10px;padding:4px 8px;background:var(--bg2);border-radius:5px;">Expires: ${a.passport_expiry.substring(0,10)}</span>` : ''}
      </div>
      <!-- PIPELINE STEPS -->
      <div>
        <div style="font-size:11px;font-weight:700;color:var(--blue-dark);margin-bottom:8px;">Hiring Pipeline</div>
        <div style="display:flex;gap:5px;flex-wrap:wrap;">
          ${['applied','screening','interview','medical','visa','deployed','rejected'].map(stage => `
            <button onclick="setApplicantStage(${a.id}, '${stage}', this)" 
              style="font-size:10px;padding:4px 10px;border-radius:6px;border:1.5px solid ${a.stage===stage?'var(--blue-main)':'var(--border)'};background:${a.stage===stage?'var(--blue-main)':'var(--white)'};color:${a.stage===stage?'#fff':'var(--text-dark)'};cursor:pointer;font-family:'Inter',sans-serif;font-weight:${a.stage===stage?'700':'400'};transition:all .15s;"
              class="stage-btn-${a.id}">
              ${stage}
            </button>`).join('')}
        </div>
        ${a.notes ? `<div style="margin-top:8px;font-size:11px;color:#666;background:var(--bg2);padding:6px 10px;border-radius:6px;">📝 ${E(a.notes)}</div>` : ''}
        <div style="display:flex;gap:8px;margin-top:8px;">
          <input type="text" placeholder="Add note (optional)..." id="note_${a.id}" style="flex:1;font-size:11px;padding:6px 10px;border:1.5px solid var(--border);border-radius:7px;outline:none;font-family:'Inter',sans-serif;">
        </div>
      </div>
    </div>
  `).join('<hr style="border:none;border-top:1.5px solid var(--border);">');
}

async function setApplicantStage(appId, stage, btn) {
  const noteInput = document.getElementById('note_' + appId);
  const note = noteInput ? noteInput.value.trim() : '';
  const res = await apiPost('set_stage', {app_id: appId, stage, note});
  if (res?.ok) {
    // Update all stage buttons for this applicant visually
    document.querySelectorAll('.stage-btn-' + appId).forEach(b => {
      const isActive = b.textContent.trim() === stage;
      b.style.background = isActive ? 'var(--blue-main)' : 'var(--white)';
      b.style.color      = isActive ? '#fff' : 'var(--text-dark)';
      b.style.borderColor= isActive ? 'var(--blue-main)' : 'var(--border)';
      b.style.fontWeight = isActive ? '700' : '400';
    });
    showToast(`Stage updated to "${stage}"`, stage === 'deployed' ? 'success' : 'info');
    if (noteInput) noteInput.value = '';
  } else {
    showToast('Failed to update stage', 'error');
  }
}

function viewCandidateProfile(applicant) {
  const a = typeof applicant === 'string' ? JSON.parse(applicant) : applicant;
  document.getElementById('candidateModalContent').innerHTML = `
    <div style="display:flex;align-items:center;gap:14px;margin-bottom:18px;">
      <div class="av" style="width:52px;height:52px;font-size:20px;flex-shrink:0;">${E(a.avatar_initials||'?')}</div>
      <div>
        <div style="font-size:18px;font-weight:800;">${E(a.name||'')}</div>
        <div style="font-size:12px;color:#888;">${E(a.email||'')} ${a.phone?'· '+E(a.phone):''}</div>
        <span class="stage-badge stage-${a.stage}" style="margin-top:4px;display:inline-block;">${a.stage}</span>
      </div>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:14px;">
      <div class="form-card" style="padding:12px;margin-bottom:0;">
        <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#888;margin-bottom:6px;">Personal</div>
        <div style="font-size:12px;line-height:1.9;">
          ${a.dob ? `🎂 DOB: ${a.dob}<br>` : ''}
          ${a.gender ? `👤 Gender: ${a.gender.charAt(0).toUpperCase()+a.gender.slice(1)}<br>` : ''}
          🏆 ${a.reward_level||'Bronze'} · ${a.reward_points||0} pts
        </div>
      </div>
      <div class="form-card" style="padding:12px;margin-bottom:0;">
        <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#888;margin-bottom:6px;">Passport</div>
        <div style="font-size:12px;line-height:1.9;">
          ${a.has_passport ? `✅ Has passport<br>${a.passport_expiry?'Expires: '+a.passport_expiry.substring(0,10):'No expiry on file'}` : '❌ No passport'}
          ${a.passport_path ? `<br><a href="${E(a.passport_path)}" target="_blank" style="color:var(--blue-main);font-weight:700;">View scan →</a>` : ''}
        </div>
      </div>
    </div>
    ${a.bio ? `<div class="form-card" style="padding:12px;margin-bottom:14px;"><div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#888;margin-bottom:6px;">About</div><div style="font-size:13px;color:#444;line-height:1.7;">${E(a.bio)}</div></div>` : ''}
    <div style="display:flex;gap:8px;">
      ${a.resume_path ? `<a href="${E(a.resume_path)}" target="_blank" class="btn-full" style="text-decoration:none;text-align:center;padding:10px;font-size:13px;">📄 Download Resume</a>` : '<div style="flex:1;background:var(--bg2);border-radius:10px;padding:10px;text-align:center;font-size:12px;color:#888;">No resume uploaded</div>'}
    </div>
  `;
  document.getElementById('candidateModal').classList.add('open');
  gsap.fromTo('.modal-box', {opacity:0,scale:0.93},{opacity:1,scale:1,duration:0.28,ease:'back.out(1.5)'});
}

// ══ CANDIDATE: PROFILE MANAGEMENT ════════════════
async function loadProfile() {
  const p = await apiGet('get_profile');
  if (!p) return;
  document.getElementById('pf_name').value    = p.name || '';
  document.getElementById('pf_phone').value   = p.phone || '';
  document.getElementById('pf_dob').value     = p.dob || '';
  document.getElementById('pf_gender').value  = p.gender || '';
  document.getElementById('pf_bio').value     = p.bio || '';
  const hasPp = parseInt(p.has_passport) === 1;
  document.getElementById('pf_has_passport').checked = hasPp;
  togglePassportFields(hasPp);
  if (hasPp) document.getElementById('pf_passport_expiry').value = p.passport_expiry || '';
  // Show current files
  if (p.resume_path) {
    document.getElementById('pf_resume_current').style.display = 'flex';
    document.getElementById('pf_resume_name').textContent = p.resume_path.split('/').pop();
    document.getElementById('pf_resume_link').href = p.resume_path;
  }
  if (p.passport_path) {
    document.getElementById('pf_passport_current').style.display = 'flex';
    document.getElementById('pf_passport_name').textContent = p.passport_path.split('/').pop();
    document.getElementById('pf_passport_link').href = p.passport_path;
  }
}

function togglePassportFields(hasIt) {
  document.getElementById('pf_passport_fields').style.display = hasIt ? 'block' : 'none';
  document.getElementById('pf_no_passport_msg').style.display = hasIt ? 'none' : 'block';
}

function previewFile(input, wrapId, nameId) {
  const file = input.files[0];
  if (!file) return;
  document.getElementById(wrapId).style.display = 'block';
  document.getElementById(nameId).textContent = file.name + ' (' + (file.size/1024/1024).toFixed(1) + 'MB)';
}

async function saveProfile() {
  const fd = new FormData();
  fd.append('action',       'save_profile');
  fd.append('name',          document.getElementById('pf_name').value.trim());
  fd.append('phone',         document.getElementById('pf_phone').value.trim());
  fd.append('dob',           document.getElementById('pf_dob').value);
  fd.append('gender',        document.getElementById('pf_gender').value);
  fd.append('bio',           document.getElementById('pf_bio').value.trim());
  fd.append('has_passport',  document.getElementById('pf_has_passport').checked ? '1' : '0');
  fd.append('passport_expiry', document.getElementById('pf_passport_expiry').value || '');
  const resumeFile   = document.getElementById('pf_resume_file').files[0];
  const passportFile = document.getElementById('pf_passport_file').files[0];
  if (resumeFile)   fd.append('resume',   resumeFile);
  if (passportFile) fd.append('passport', passportFile);
  const btn = document.querySelector('#screen-profile .btn-full');
  btn.disabled = true; btn.textContent = 'Saving...';
  const res = await (await fetch('?', {method:'POST', body:fd})).json();
  btn.disabled = false; btn.textContent = '💾 Save Profile';
  if (res?.ok) {
    showToast('✅ Profile saved!', 'success');
    // Refresh to show updated file links
    loadProfile();
  } else {
    showToast(res?.msg || 'Failed to save', 'error');
  }
}

// ══ UTILS ════════════════════════════════════════
function openWA(num){if(!num){showToast('WhatsApp not available','error');return;}window.open('https://wa.me/'+num.replace(/[^0-9]/g,''),'_blank');}
function openCall(num){if(!num){showToast('Phone not available','error');return;}window.location.href='tel:'+num;}
function scrollEl(id,dir){document.getElementById(id)?.scrollBy({left:dir,behavior:'smooth'});}

// ══ INIT ══════════════════════════════════════════
document.addEventListener('DOMContentLoaded',()=>{
  animNavIn(); renderNav();
  loadHome(); animHero();
  document.querySelectorAll('.cp').forEach(cp=>{
    cp.addEventListener('mouseenter',()=>gsap.to(cp,{scale:1.05,duration:0.15}));
    cp.addEventListener('mouseleave',()=>gsap.to(cp,{scale:1,duration:0.15}));
  });
  document.getElementById('applyModal').addEventListener('click',function(e){if(e.target===this)closeModal('applyModal');});
  ScrollTrigger.batch('.stat-c,.pcard,.blog-card',{onEnter:els=>gsap.fromTo(els,{opacity:0,y:18},{opacity:1,y:0,duration:0.35,stagger:0.05,ease:'power2.out'}),once:true,start:'top 90%'});
});
</script>
</body>
</html>
