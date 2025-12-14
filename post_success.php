<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Property Added</title>
  <style>
    body {
      margin: 0;
      padding: 0;
      font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
      background: #f0f4f8;
      display: flex;

      justify-content: center;
      height: 100vh;
    }

    .container {
      align-self: center;
      background: #ffffff;
      padding: 40px;
      border: #2e7d32 solid 2px;
      border-radius: 12px;
      box-shadow: 0 6px 20px rgba(0, 0, 0, 0.1);
      text-align: center;
      max-width: 400px;
      height: 280px;

      width: 70%;
      position: relative;
    }

    .container h1 {
      color: #2e7d32;
      font-size: 28px;
    }

    .container p {
      color: #555;
      font-size: 16px;
    }

    .success-icon {
      font-size: 60px;
      color: #4caf50;
    }

    .backhome {
      position: relative;
      top: 30px;
    }

    .btn {
      align-self: flex-end;
      background-color: #2e7d32;
      color: white;
      padding: 12px 24px;
      text-decoration: none;
      border-radius: 6px;
      font-weight: bold;
      transition: background-color 0.3s ease;
      margin-top: 20px;
    }

    .btn:hover {
      background-color: #256528;
    }
  </style>
</head>

<body>
  <div class="container">
    <div class="success-icon">✔️</div>
    <h1>Property Added Successfully!</h1>
    <p>Your property has been listed and is pending approval.</p>
    <p class="backhome"><a href="Dashboard/homeowner_dashboard.php" class="btn">Back to Home</a></p>
  </div>
</body>

</html>