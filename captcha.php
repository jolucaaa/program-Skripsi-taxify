<?php
session_start();

// Set header untuk menghasilkan gambar
header("Content-type: image/png");
header("Cache-Control: no-cache, must-revalidate");
header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");

// Membuat gambar baru dengan ukuran yang lebih besar
$width = 150;
$height = 50;
$image = imagecreatetruecolor($width, $height);

// Tentukan warna latar belakang dan teks
$bg_color = imagecolorallocate($image, 249, 250, 251); // Light gray background
$text_color = imagecolorallocate($image, 37, 99, 235); // Blue text
$line_color = imagecolorallocate($image, 203, 213, 225); // Light gray lines
$noise_color = imagecolorallocate($image, 148, 163, 184); // Muted noise

// Isi latar belakang dengan warna
imagefill($image, 0, 0, $bg_color);

// Tambahkan garis-garis noise untuk keamanan
for ($i = 0; $i < 5; $i++) {
    imageline($image, rand(0, $width), rand(0, $height), rand(0, $width), rand(0, $height), $line_color);
}

// Tambahkan noise points
for ($i = 0; $i < 50; $i++) {
    imagesetpixel($image, rand(0, $width), rand(0, $height), $noise_color);
}

// Membuat teks CAPTCHA acak (campuran huruf dan angka)
$characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // Menghilangkan karakter yang membingungkan
$captcha_text = '';
$length = 5;

for ($i = 0; $i < $length; $i++) {
    $captcha_text .= $characters[rand(0, strlen($characters) - 1)];
}

// Simpan teks CAPTCHA di sesi
$_SESSION['captcha'] = $captcha_text;

// Menggunakan font built-in jika TTF tidak tersedia
// Coba gunakan font TTF jika tersedia, jika tidak gunakan font built-in
$font_path = __DIR__ . '/assets/fonts/arial.ttf';
$font_size = 24;

// Tentukan posisi teks (center) - gunakan font built-in yang lebih besar
$font = 5; // Font size 5 (besar)
$text_width = imagefontwidth($font) * strlen($captcha_text);
$text_height = imagefontheight($font);
$x = ($width - $text_width) / 2;
$y = ($height + $text_height) / 2;

// Gambar setiap karakter dengan posisi sedikit acak untuk keamanan
for ($i = 0; $i < strlen($captcha_text); $i++) {
    $char = $captcha_text[$i];
    $char_x = $x + ($i * imagefontwidth($font)) + rand(-2, 2);
    $char_y = $y - 15 + rand(-3, 3);
    imagestring($image, $font, $char_x, $char_y, $char, $text_color);
}

// Tambahkan border
imagerectangle($image, 0, 0, $width - 1, $height - 1, $line_color);

// Output gambar sebagai PNG
imagepng($image);

// Hancurkan gambar setelah output untuk membebaskan memori
imagedestroy($image);
?>

