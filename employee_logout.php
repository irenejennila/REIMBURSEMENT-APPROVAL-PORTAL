<?php
session_start();
unset($_SESSION['logged_in']);
unset($_SESSION['employee_id']);
unset($_SESSION['employee_name']);
header('Location: login.php');
exit;
