<?php
require 'config.php';
redirect(empty($_SESSION['uid']) ? 'login.php' : 'dashboard.php');
