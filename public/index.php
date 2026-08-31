<?php

// Load Composer's autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// Load environment variables
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
try {
    $dotenv->load();
    $dotenv->required(['DB_HOST', 'DB_NAME', 'DB_USER', 'MAIL_HOST', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'APP_URL']);
    $dotenv->createImmutable(['MAIL_PORT', 'MAIL_ENCRYPTION', 'MAIL_FROM_EMAIL', 'MAIL_FROM_NAME']);
} catch (Dotenv\Exception\InvalidPathException $e) {
    die("Error: .env file not found or not properly configured. " . $e->getMessage());
} catch (Dotenv\Exception\ValidationException $e) {
    die("Error: Missing required environment variables. " . $e->getMessage());
}


// Load application configuration (defines constants like APP_NAME, LOGO_PATH etc.)
require_once __DIR__ . '/../app/Config/App.php';

use App\Core\Router;
use App\Core\Session;

// Start session
Session::start();

$router = new Router();

// Define Routes
// Authentication Routes
$router->addRoute('GET', '/admin/login', 'AuthController@showLogin');
$router->addRoute('POST', '/admin/login', 'AuthController@login');
$router->addRoute('GET', '/admin/logout', 'AuthController@logout');

// Fee Payment Module Routes (requires authentication)
$router->addRoute('GET', '/admin/fees', 'FeeController@showSearch');
$router->addRoute('POST', '/admin/fees/search', 'FeeController@searchStudent');
$router->addRoute('GET', '/admin/fees/student/{student_id}', 'FeeController@showStudentFees');
$router->addRoute('POST', '/admin/fees/process_payment', 'FeeController@processPayment');
$router->addRoute('GET', '/admin/fees/confirm_payment', 'FeeController@confirmPayment'); // For GET after POST redirection
$router->addRoute('POST', '/admin/fees/confirm_payment', 'FeeController@confirmPayment'); // For POST to process
$router->addRoute('GET', '/admin/fees/receipt/{payment_id}', 'FeeController@viewReceipt');
$router->addRoute('GET', '/admin/fees/download_receipt/{payment_id}', 'FeeController@downloadReceipt');
$router->addRoute('POST', '/admin/fees/update_parent_email', 'FeeController@updateParentEmail');


// Execute the router
$router->dispatch();
