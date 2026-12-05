<?php
require __DIR__.'/session.php';
if ($_SERVER['REQUEST_METHOD'] === 'GET') { echo json_encode(['configured'=>!empty($_SESSION['api_key']), 'csrf'=>$_SESSION['csrf']]); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405, 'روش درخواست مجاز نیست.');
requireCsrf();
$raw = file_get_contents('php://input', false, null, 0, 4097);
if (strlen($raw)>4096) fail(413, 'درخواست بیش از حد بزرگ است.');
$body = json_decode($raw, true);
if (!is_array($body)) fail(400, 'درخواست معتبر نیست.');
if (($body['action'] ?? '') === 'clear') { unset($_SESSION['api_key'], $_SESSION['models']); session_regenerate_id(true); echo json_encode(['configured'=>false]); exit; }
$key = $body['key'] ?? null;
if (!is_string($key) || strlen($key)>512 || !preg_match('/^[A-Za-z0-9_\-\.]{8,512}$/', $key)) fail(400, 'کلید API معتبر نیست.');
session_regenerate_id(true);
$_SESSION['api_key'] = $key;
unset($_SESSION['models']);
echo json_encode(['configured'=>true]);
