<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

$DEFAULT_BRANCH = 'main';
$branch = $_GET['branch'] ?? $DEFAULT_BRANCH;
$branch = trim((string) $branch);
if ($branch === '') { $branch = $DEFAULT_BRANCH; }

$DATA_DIR = __DIR__ . '/data';
$QUEUE    = $DATA_DIR . '/queue.json';

if (!file_exists($QUEUE)) { echo json_encode(['message'=>null]); exit; }

$retry = 0;
do {
  $h = fopen($QUEUE, 'c+');
  if (!$h) { usleep(50000); continue; }
  flock($h, LOCK_EX);
  $data = stream_get_contents($h);
  $arr = $data ? json_decode($data, true) : [];
  if (!is_array($arr)) $arr = [];

  $msg = null;
  if (!empty($arr)) {
    $idx = null;
    foreach ($arr as $i => $item) {
      if (!is_array($item)) { $item = []; }
      $itemBranch = $item['branch'] ?? $DEFAULT_BRANCH;
      $itemBranch = trim((string) $itemBranch);
      if ($itemBranch === '') { $itemBranch = $DEFAULT_BRANCH; }
      if ($itemBranch === $branch) { $idx = $i; break; }
    }

    if ($idx !== null) {
      $msg = $arr[$idx];
      array_splice($arr, $idx, 1);
      if (is_array($msg)) {
        if (!array_key_exists('branch', $msg) || trim((string) $msg['branch']) === '') {
          $msg['branch'] = $DEFAULT_BRANCH;
        }
      }

      ftruncate($h, 0); rewind($h);
      fwrite($h, json_encode($arr, JSON_UNESCAPED_UNICODE));
      fflush($h);
    }
  }
  flock($h, LOCK_UN); fclose($h);

  echo json_encode(['message'=>$msg], JSON_UNESCAPED_UNICODE);
  exit;
} while (++$retry < 3);

http_response_code(500);
echo json_encode(['message'=>null, 'error'=>'io failure']);
