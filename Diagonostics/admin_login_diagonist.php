<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>Admin Login Diagnostic Tool</h1>";
echo "<pre>";

// Database connection
$host = 'localhost';
$dbname = 'home_rental_system';
$username = 'root';
$password = '';

echo "Step 1: Testing database connection...\n";
try {
  $conn = new mysqli($host, $username, $password, $dbname);

  if ($conn->connect_error) {
    throw new Exception("Database connection failed: " . $conn->connect_error);
  }

  echo "✅ Database connection successful!\n\n";
} catch (Exception $e) {
  echo "❌ " . $e->getMessage() . "\n";
  echo "</pre>";
  exit;
}

echo "Step 2: Checking admin tables...\n";

// Check if admin table exists
$result = $conn->query("SHOW TABLES LIKE 'admin'");
$adminTableExists = $result->num_rows > 0;

// Check if admins table exists
$result = $conn->query("SHOW TABLES LIKE 'admins'");
$adminsTableExists = $result->num_rows > 0;

if (!$adminTableExists && !$adminsTableExists) {
  echo "❌ Neither 'admin' nor 'admins' table exists!\n";

  echo "\nCreating 'admins' table and adding a default admin account...\n";

  // Create admins table
  $createTable = $conn->query("CREATE TABLE `admins` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `username` varchar(50) NOT NULL,
        `password` varchar(255) NOT NULL,
        `email` varchar(100) NOT NULL,
        `first_name` varchar(50) NOT NULL,
        `last_name` varchar(50) NOT NULL,
        `phone` varchar(20) NOT NULL,
        `is_super_admin` tinyint(1) NOT NULL DEFAULT 0,
        `status` enum('active','inactive','suspended') NOT NULL DEFAULT 'active',
        `created_by` int(11) DEFAULT NULL,
        `created_at` datetime NOT NULL,
        `last_login` datetime DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `username` (`username`),
        UNIQUE KEY `email` (`email`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  if ($createTable) {
    echo "✅ 'admins' table created successfully\n";

    // Insert default admin
    $default_password = password_hash('Admin@123', PASSWORD_DEFAULT);
    $insertAdmin = $conn->query("INSERT INTO `admins` (`username`, `password`, `email`, `first_name`, `last_name`, `phone`, `is_super_admin`, `status`, `created_at`)
            VALUES ('superadmin', '$default_password', 'admin@homerentalsystem.com', 'Super', 'Admin', '1234567890', 1, 'active', NOW())");

    if ($insertAdmin) {
      echo "✅ Default admin account created:\n";
      echo "   Username: superadmin\n";
      echo "   Password: Admin@123\n";
    } else {
      echo "❌ Failed to create default admin account: " . $conn->error . "\n";
    }
  } else {
    echo "❌ Failed to create 'admins' table: " . $conn->error . "\n";
  }
} else {
  if ($adminTableExists) {
    echo "✅ 'admin' table exists\n";

    // Check admin table structure
    $result = $conn->query("DESCRIBE admin");
    $hasPasswordColumn = false;
    $passwordColumnType = "";

    while ($row = $result->fetch_assoc()) {
      if ($row['Field'] == 'password') {
        $hasPasswordColumn = true;
        $passwordColumnType = $row['Type'];
        break;
      }
    }

    if ($hasPasswordColumn) {
      echo "✅ 'password' column exists in 'admin' table (Type: $passwordColumnType)\n";

      // Check if there are any records
      $result = $conn->query("SELECT COUNT(*) as count FROM admin");
      $row = $result->fetch_assoc();

      if ($row['count'] > 0) {
        echo "✅ 'admin' table has {$row['count']} records\n";

        // Check a sample password
        $result = $conn->query("SELECT username, password FROM admin LIMIT 1");
        $admin = $result->fetch_assoc();

        echo "   Sample admin username: {$admin['username']}\n";
        echo "   Password hash: " . substr($admin['password'], 0, 20) . "...\n";

        if (strlen($admin['password']) < 20) {
          echo "⚠️ Password appears to be stored in plain text or using weak hashing!\n";
        } else if (strpos($admin['password'], '$2y$') === 0 || strpos($admin['password'], '$2a$') === 0) {
          echo "✅ Password appears to be hashed with bcrypt\n";
        } else if (strpos($admin['password'], '$argon2i$') === 0 || strpos($admin['password'], '$argon2id$') === 0) {
          echo "✅ Password appears to be hashed with Argon2\n";
        } else {
          echo "⚠️ Password is hashed, but not with a recognized secure algorithm\n";
        }
      } else {
        echo "❌ 'admin' table has no records!\n";
      }
    } else {
      echo "❌ 'password' column does not exist in 'admin' table!\n";
    }
  }

  if ($adminsTableExists) {
    echo "✅ 'admins' table exists\n";

    // Check admins table structure
    $result = $conn->query("DESCRIBE admins");
    $hasPasswordColumn = false;
    $passwordColumnType = "";

    while ($row = $result->fetch_assoc()) {
      if ($row['Field'] == 'password') {
        $hasPasswordColumn = true;
        $passwordColumnType = $row['Type'];
        break;
      }
    }

    if ($hasPasswordColumn) {
      echo "✅ 'password' column exists in 'admins' table (Type: $passwordColumnType)\n";

      // Check if there are any records
      $result = $conn->query("SELECT COUNT(*) as count FROM admins");
      $row = $result->fetch_assoc();

      if ($row['count'] > 0) {
        echo "✅ 'admins' table has {$row['count']} records\n";

        // Check a sample password
        $result = $conn->query("SELECT username, password FROM admins LIMIT 1");
        $admin = $result->fetch_assoc();

        echo "   Sample admin username: {$admin['username']}\n";
        echo "   Password hash: " . substr($admin['password'], 0, 20) . "...\n";

        if (strlen($admin['password']) < 20) {
          echo "⚠️ Password appears to be stored in plain text or using weak hashing!\n";
        } else if (strpos($admin['password'], '$2y$') === 0 || strpos($admin['password'], '$2a$') === 0) {
          echo "✅ Password appears to be hashed with bcrypt\n";
        } else if (strpos($admin['password'], '$argon2i$') === 0 || strpos($admin['password'], '$argon2id$') === 0) {
          echo "✅ Password appears to be hashed with Argon2\n";
        } else {
          echo "⚠️ Password is hashed, but not with a recognized secure algorithm\n";
        }
      } else {
        echo "❌ 'admins' table has no records!\n";

        // Add a default admin
        echo "\nAdding a default admin account to 'admins' table...\n";
        $default_password = password_hash('Admin@123', PASSWORD_DEFAULT);
        $insertAdmin = $conn->query("INSERT INTO `admins` (`username`, `password`, `email`, `first_name`, `last_name`, `phone`, `is_super_admin`, `status`, `created_at`)
                    VALUES ('superadmin', '$default_password', 'admin@homerentalsystem.com', 'Super', 'Admin', '1234567890', 1, 'active', NOW())");

        if ($insertAdmin) {
          echo "✅ Default admin account created:\n";
          echo "   Username: superadmin\n";
          echo "   Password: Admin@123\n";
        } else {
          echo "❌ Failed to create default admin account: " . $conn->error . "\n";
        }
      }
    } else {
      echo "❌ 'password' column does not exist in 'admins' table!\n";
    }
  }
}

echo "\nStep 3: Checking authentication file...\n";

// Check if admin_auth.php exists in Backend folder
if (file_exists('Backend/admin_auth.php')) {
  echo "✅ 'Backend/admin_auth.php' file exists\n";

  // Read the file to check for common issues
  $authFile = file_get_contents('Backend/admin_auth.php');

  if (strpos($authFile, 'admins') !== false) {
    echo "✅ Authentication file references 'admins' table\n";
  } else if (strpos($authFile, 'admin') !== false) {
    echo "⚠️ Authentication file references 'admin' table, but you have both 'admin' and 'admins' tables\n";
  } else {
    echo "❌ Authentication file doesn't seem to reference any admin table!\n";
  }

  if (strpos($authFile, 'password_verify') !== false) {
    echo "✅ Authentication file uses 'password_verify()' for password checking\n";
  } else {
    echo "⚠️ Authentication file doesn't use 'password_verify()'. It might be using insecure password comparison!\n";
  }
} else {
  echo "❌ 'Backend/admin_auth.php' file does not exist!\n";
}

echo "\nStep 4: Checking form action in admin_login.php...\n";

// Check if admin_login.php exists
if (file_exists('admin_login.php')) {
  echo "✅ 'admin_login.php' file exists\n";

  // Read the file to check the form action
  $loginFile = file_get_contents('admin_login.php');

  if (preg_match('/<form.*?action=["\']([^"\']*)["\'].*?>/is', $loginFile, $matches)) {
    $formAction = $matches[1];
    echo "   Form action is set to: '$formAction'\n";

    if ($formAction == 'Backend/admin_auth.php') {
      echo "✅ Form action correctly points to 'Backend/admin_auth.php'\n";
    } else {
      echo "❌ Form action does not point to 'Backend/admin_auth.php'!\n";
      echo "   This needs to be fixed for the login to work correctly.\n";
    }
  } else {
    echo "❌ Could not find form action in admin_login.php!\n";
  }
} else {
  echo "❌ 'admin_login.php' file does not exist!\n";
}

echo "\n📋 SUMMARY OF FINDINGS:";

if ($adminTableExists && $adminsTableExists) {
  echo "\n⚠️ Both 'admin' and 'admins' tables exist. This could cause confusion in the authentication process.";
  echo "\n   The authentication script might be trying to use one table while your credentials are in the other.";
}

if (!file_exists('Backend/admin_auth.php')) {
  echo "\n❌ The authentication file 'Backend/admin_auth.php' does not exist!";
} else if (file_exists('admin_login.php') && strpos(file_get_contents('admin_login.php'), 'Backend/admin_auth.php') === false) {
  echo "\n❌ The form in 'admin_login.php' is not pointing to the correct authentication file path.";
}

echo "\n\n📝 RECOMMENDED FIXES:";

if ($adminTableExists && $adminsTableExists) {
  echo "\n1. Decide which table to use ('admin' or 'admins') and update your authentication script accordingly.";
  echo "\n   If you're not sure, use 'admins' as it's the more standard naming convention.";
}

if (!file_exists('Backend/admin_auth.php')) {
  echo "\n2. Create the 'Backend/admin_auth.php' file or move your existing authentication file to this location.";
} else if (file_exists('admin_login.php') && strpos(file_get_contents('admin_login.php'), 'Backend/admin_auth.php') === false) {
  echo "\n2. Update the form action in 'admin_login.php' to point to 'Backend/admin_auth.php'.";
}

echo "\n3. Try logging in with these credentials:";
echo "\n   Username: superadmin";
echo "\n   Password: Admin@123";

echo "\n\n4. If you're still having issues, check the server error logs for more details.";

echo "\n\nDiagnostic process completed.";
echo "</pre>";
