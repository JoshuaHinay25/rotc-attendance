<?php
// config/mail_config.php
// Email configuration for PHPMailer

// For Gmail SMTP (Recommended)
define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_USERNAME', 'sotiljoshua25@gmail.com'); // Replace with your Gmail
define('MAIL_PASSWORD', 'nwio nggp wkdj yxnm'); // Replace with your Gmail App Password
define('MAIL_ENCRYPTION', 'tls');
define('MAIL_FROM_ADDRESS', 'sotiljoshua25@gmail.com'); // Same as username or different
define('MAIL_FROM_NAME', 'ROTC Attendance System');
define('MAIL_REPLY_TO', 'noreply@rotc-system.com');
define('MAIL_DEBUG', false); // Set to true for debugging

// For Company/Office Email (Alternative)
/*
define('MAIL_HOST', 'mail.yourcompany.com');
define('MAIL_PORT', 587);
define('MAIL_USERNAME', 'noreply@yourcompany.com');
define('MAIL_PASSWORD', 'your-password');
define('MAIL_ENCRYPTION', 'tls');
define('MAIL_FROM_ADDRESS', 'noreply@yourcompany.com');
define('MAIL_FROM_NAME', 'ROTC Attendance System');
define('MAIL_REPLY_TO', 'support@yourcompany.com');
define('MAIL_DEBUG', false);
*/

// For Outlook/Office 365 (Alternative)
/*
define('MAIL_HOST', 'smtp.office365.com');
define('MAIL_PORT', 587);
define('MAIL_USERNAME', 'your-email@outlook.com');
define('MAIL_PASSWORD', 'your-password');
define('MAIL_ENCRYPTION', 'tls');
define('MAIL_FROM_ADDRESS', 'your-email@outlook.com');
define('MAIL_FROM_NAME', 'ROTC Attendance System');
define('MAIL_REPLY_TO', 'noreply@outlook.com');
define('MAIL_DEBUG', false);
*/
?>