<?php
// 🔒 Mostrar errores solo en desarrollo
ini_set('display_errors', 1);
error_reporting(E_ALL);

// 🔹 Credenciales (las que mostraste en Hostinger)
$host = "localhost"; 
$dbname = "u910345901_maxytoys";   // Base de datos completa (con prefijo)
$username = "u910345901_maxytoys"; // Usuario con prefijo
$password = "Maxytoys21991!";      // Tu contraseña segura

try {
    // Conexión PDO
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);

    // Configuración de PDO
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); // Excepciones
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC); // fetch() devuelve array asociativo
    
    // ✅ Conexión exitosa
    // echo "Conectado a la base de datos correctamente";  // <- Puedes probar con esto
} catch (PDOException $e) {
    die("❌ Error de conexión: " . $e->getMessage());
}
