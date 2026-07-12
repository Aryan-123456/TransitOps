<?php
// 403 Forbidden page for role violations
http_response_code(403);
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>403 Forbidden – TransitOps</title>
<style>
  body{background:#0e0e0e;color:#e8e8e8;font-family:system-ui,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}
  .box{text-align:center;padding:48px}
  h1{font-size:72px;color:#e8951a;margin:0}
  p{color:#999;font-size:14px}
  a{color:#e8951a;text-decoration:none;border:1px solid #e8951a;padding:8px 20px;border-radius:4px;display:inline-block;margin-top:16px}
</style>
</head>
<body>
<div class="box">
  <h1>403</h1>
  <h2>Access Denied</h2>
  <p>You don't have permission to view this page.</p>
  <a href="../public/dashboard.php">← Dashboard</a>
</div>
</body>
</html>
