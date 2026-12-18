<?php
/**
 * mail_config.example.php — copy to mail_config.php and fill in.
 * mail_config.php is git-ignored so the SMTP password never lands in the repository.
 *
 * Gmail: turn on 2-step verification, create an "App password" and use it as SMTP_PASS.
 * cPanel mail: host mail.your_domain.com, port 465, the mailbox address + its password.
 */

const SMTP_HOST      = 'smtp.gmail.com';
const SMTP_PORT      = 465;                 // 465 = SSL, 587 = STARTTLS
const SMTP_USER      = '';                  // e.g. noreply@your_domain.com
const SMTP_PASS      = '';                  // mailbox / app password
const MAIL_FROM      = '';                  // empty = same as SMTP_USER
const MAIL_FROM_NAME = 'Swarna Manager';

/**
 * Local testing only: true = don't send, write the email (with the code) to the PHP error log
 * (XAMPP: C:\xampp\php\logs\php_error_log). The code still never reaches the browser.
 * MUST be false on a live server.
 */
const MAIL_DEV_LOG = false;

/**
 * Host's certificate doesn't match SMTP_HOST (common with mail.yourdomain.com on shared hosting)?
 * Best: use the server host name shown in cPanel > Email Accounts > Connect Devices.
 * Otherwise set this to false.
 */
const SMTP_VERIFY_SSL = true;

/** mail_test.php?key=…&to=you@gmail.com shows every SMTP step. Set a long secret to use it, '' to switch it off. */
const MAIL_TEST_KEY = '';
