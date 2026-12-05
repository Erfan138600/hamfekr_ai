<?php
require __DIR__.'/session.php';
if ($_SERVER['REQUEST_METHOD'] !== 'GET') fail(405, 'روش درخواست مجاز نیست.');
$key = (string)($_SESSION['api_key'] ?? '');
if (!$key) fail(401, 'ابتدا کلید API را وارد کنید.');
if (!function_exists('curl_init')) fail(500, 'افزونه cURL فعال نیست.');
$ch = curl_init('https://freemodel.in/v1/models');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>12, CURLOPT_TIMEOUT=>25, CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key]]);
$res=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
if ($res===false || $status<200 || $status>=300) fail(502, 'دریافت مدل‌ها ناموفق بود. کلید و دسترسی models:read را بررسی کنید.');
$body=json_decode($res,true); $models=[]; $allowed=[];
foreach (($body['data']??[]) as $item) {
  if (!is_array($item) || ($item['type']??'chat') !== 'chat') continue;
  $id=$item['id']??''; if (!is_string($id) || !preg_match('/^[A-Za-z0-9._-]{1,100}$/',$id)) continue;
  $caps=is_array($item['capabilities']??null)?$item['capabilities']:[];
  $vision=($item['supports_vision']??false)===true || in_array('vision',$caps,true) || in_array('image',is_array($item['input_modalities']??null)?$item['input_modalities']:[],true);
  $name=$item['display_name']??$item['name']??$id; if (!is_string($name)) $name=$id;
  $models[]=['id'=>$id,'name'=>mb_substr_exists($name),'vision'=>$vision]; $allowed[$id]=$vision;
}
function mb_substr_exists(string $s): string { return function_exists('mb_substr') ? mb_substr($s,0,100) : substr($s,0,200); }
if (!$models) fail(502, 'هیچ مدل چتی در فهرست سرویس پیدا نشد.');
$_SESSION['models']=$allowed;
echo json_encode(['models'=>$models],JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
