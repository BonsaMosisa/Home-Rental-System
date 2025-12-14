<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Registration Successful - Home Rental System</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
  <style>
    :root {
      --primary: #10B981;
      --primary-hover: #059669;
      --secondary: #F3F4F6;
      --secondary-hover: #E5E7EB;
      --text: #374151;
      --text-light: #6B7280;
    }

    body {
      font-family: 'Inter', sans-serif;
      margin: 0;
      padding: 0;
      background-color: #F9FAFB;
      color: var(--text);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .container {
      max-width: 400px;
      width: 80%;
      margin: 2rem auto;
      padding: 3rem 2.5rem;
      background-color: white;
      border-radius: 32px;
      border: #10B981 5px solid;
      box-shadow: 0 4px 24px rgba(0, 0, 0, 0.08);
      text-align: center;
      position: relative;
      overflow: hidden;
    }

    .container::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 8px;

    }

    .success-icon {
      width: 100px;
      height: 100px;
      margin: 0 auto 1.5rem;
      display: flex;
      align-items: center;
      justify-content: center;
      background-color: #ECFDF5;
      border-radius: 50%;
      border: 4px solid var(--primary);
    }

    .success-icon i {
      font-size: 48px;
      color: var(--primary);
    }

    .success-message h1 {
      color: var(--primary);
      margin: 0 0 1rem;
      font-size: 28px;
      font-weight: 700;
    }

    .success-message p {
      color: var(--text-light);
      line-height: 1.6;
      margin-bottom: 1.5rem;
      font-size: 16px;
    }

    .cta-buttons {
      display: flex;
      justify-content: center;
      gap: 16px;
      margin-top: 2rem;
      flex-wrap: wrap;
    }

    .btn {
      padding: 12px 28px;
      border-radius: 8px;
      border: none;
      cursor: pointer;
      font-weight: 600;
      transition: all 0.3s ease;
      font-size: 15px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
    }

    .btn-primary {
      background-color: var(--primary);
      color: white;
      box-shadow: 0 2px 6px rgba(16, 185, 129, 0.3);
    }

    .btn-primary:hover {
      background-color: var(--primary-hover);
      transform: translateY(-2px);
    }

    .btn-secondary {
      background-color: var(--secondary);
      color: var(--text);
    }

    .btn-secondary:hover {
      background-color: var(--secondary-hover);
      transform: translateY(-2px);
    }

    .confetti {
      position: absolute;
      width: 10px;
      height: 10px;
      background-color: var(--primary);
      opacity: 0;
    }

    @media (max-width: 576px) {
      .container {
        padding: 2rem 1.5rem;
      }

      .success-icon {
        width: 80px;
        height: 80px;
      }

      .success-icon i {
        font-size: 36px;
      }

      .success-message h1 {
        font-size: 24px;
      }

      .cta-buttons {
        flex-direction: column;
        gap: 12px;
      }

      .btn {
        width: 100%;
      }
    }
  </style>
</head>

<body>
  <div class="container">
    <div class="success-icon">
      <i class="fas fa-check"></i>
    </div>
    <div class="success-message">
      <h1>Registration Successful!</h1>
      <p>Your account has been created successfully. We've sent a verification email to your inbox.</p>
      <p>You can now explore our platform or complete your profile to get personalized recommendations.</p>
    </div>
    <div class="cta-buttons">
      <button class="btn btn-primary" onclick="window.location.href='login.html'">
        <i class="fas fa-sign-in-alt"></i> Login Now
      </button>
      <button class="btn btn-secondary" onclick="window.location.href='index.html'">
        <i class="fas fa-home"></i> Return Home
      </button>
    </div>
  </div>


</body>

</html>