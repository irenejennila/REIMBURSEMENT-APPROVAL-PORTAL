<?php
session_start();
unset($_SESSION['pending_claim']);
echo json_encode(array('success' => true));
exit;
