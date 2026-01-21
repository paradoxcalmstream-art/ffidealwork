<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

$DEFAULT_BRANCH = 'main';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$DATA_DIR = __DIR__ . '/data';
$QUEUE    = $DATA_DIR . '/queue.json';

if (!is_dir($DATA_DIR)) { mkdir($DATA_DIR, 0775, true); }
if (!file_exists($QUEUE)) { file_put_contents($QUEUE, '[]'); }

$text = trim($_POST['text'] ?? '');
if ($text === '') { http_response_code(400); echo json_encode(['error'=>'text is required']); exit; }

$branch = $_POST['branch'] ?? ($_SESSION['branch'] ?? $DEFAULT_BRANCH);
$branch = trim((string) $branch);
if ($branch === '') { $branch = $DEFAULT_BRANCH; }

$retry = 0;
do {
  $h = fopen($QUEUE, 'c+');
  if (!$h) { usleep(50000); continue; }
  flock($h, LOCK_EX);
  $data = stream_get_contents($h);
  $arr = $data ? json_decode($data, true) : [];
  if (!is_array($arr)) $arr = [];
  $arr[] = ['ts'=>time(), 'branch'=>$branch, 'text'=>$text];     // кладём в хвост
  ftruncate($h, 0); rewind($h);
  fwrite($h, json_encode($arr, JSON_UNESCAPED_UNICODE));
  fflush($h); flock($h, LOCK_UN); fclose($h);
  echo json_encode(['status'=>'ok']); exit;
} while (++$retry < 3);

http_response_code(500);
echo json_encode(['error'=>'io failure']);
