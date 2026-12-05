<?php
declare(strict_types=1);
require __DIR__.'/session.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405, 'روش درخواست مجاز نیست.');
requireCsrf();
if (!function_exists('curl_init')) fail(500, 'افزونه cURL در PHP فعال نیست.');
$key=(string)($_SESSION['api_key']??'');
if (!$key) fail(401, 'ابتدا کلید API را از بخش تنظیمات وارد کنید.');
$models=$_SESSION['models']??[];
session_write_close();
$raw=file_get_contents('php://input',false,null,0,4500001);
if (strlen($raw)>4500000) fail(413,'حجم کل پیام‌ها یا عکس‌ها بیش از حد مجاز است.');
$input=json_decode($raw,true);
if (!is_array($input) || !isset($input['messages']) || !is_array($input['messages'])) fail(400,'پیام معتبر نیست.');
$model=$input['model']??'';
if (!is_string($model) || !array_key_exists($model,$models)) fail(400,'مدل انتخاب‌شده معتبر نیست. فهرست مدل‌ها را دوباره بارگذاری کنید.');
$vision=$models[$model]===true; $messages=[]; $imageCount=0;
foreach (array_slice($input['messages'],-30) as $m) {
  if (!is_array($m) || !in_array($m['role']??'', ['user','assistant'],true)) fail(400,'محتوای پیام معتبر نیست.');
  $content=$m['content']??null;
  if (is_string($content)) { if (trim($content)==='' || strlen($content)>350000) fail(400,'متن پیام معتبر نیست یا بیش از حد طولانی است.'); }
  elseif (is_array($content) && $m['role']==='user' && $vision) {
    if (count($content)>4 || count($content)<1) fail(400,'پیوست نامعتبر است.');
    $parts=[];
    foreach ($content as $part) {
      if (($part['type']??'')==='text' && is_string($part['text']??null) && strlen($part['text'])<=350000) $parts[]=['type'=>'text','text'=>$part['text']];
      elseif (($part['type']??'')==='image_url' && is_string($part['image_url']['url']??null)) {
        $url=$part['image_url']['url'];
        if (++$imageCount>3 || !preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#D',$url,$match)) fail(400,'تصویر معتبر نیست.');
        $bytes=base64_decode($match[2],true); if ($bytes===false || strlen($bytes)>1500000) fail(400,'حجم تصویر زیاد است.');
        $info=@getimagesizefromstring($bytes); if (!$info || ($info['mime']??'')!=='image/'.$match[1]) fail(400,'نوع تصویر معتبر نیست.');
        $parts[]=['type'=>'image_url','image_url'=>['url'=>$url]];
      } else fail(400,'پیوست نامعتبر است.');
    }
    $content=$parts;
  } else fail(400,'این مدل از تصاویر پشتیبانی نمی‌کند یا محتوای پیام نامعتبر است.');
  $messages[]=['role'=>$m['role'],'content'=>$content];
}
if (!$messages || end($messages)['role']!=='user') fail(400,'پیام آخر باید از طرف کاربر باشد.');
$ch=curl_init('https://freemodel.in/v1/chat/completions');
curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>120,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode(['model'=>$model,'messages'=>$messages],JSON_UNESCAPED_UNICODE)]);
$result=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); $err=curl_errno($ch);curl_close($ch);
if ($result===false || $err) fail(502,'اتصال به سرویس هوش مصنوعی برقرار نشد. دوباره تلاش کنید.');
$data=json_decode($result,true);
if ($status<200 || $status>=300) { $msg=match($status){401,403=>'کلید API معتبر نیست یا به این مدل دسترسی ندارد.',402=>'اعتبار حساب کافی نیست یا این مدل به اشتراک دیگری نیاز دارد.',404=>'مدل انتخابی در سرویس پیدا نشد.',429=>'محدودیت درخواست سرویس فعال شده است. کمی بعد دوباره تلاش کنید.',default=>'سرویس هوش مصنوعی پاسخ نداد (کد '.$status.').' };fail(502,$msg); }
$content=$data['choices'][0]['message']['content']??null;
if (!is_string($content) || trim($content)==='') fail(502,'پاسخ معتبری از سرویس دریافت نشد.');
echo json_encode(['content'=>$content],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
