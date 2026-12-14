<?php


class Database{

    private $host = 'localhost';
    private $db = 'gestion_equipements';
    private $user = 'root';
    private $password = '';
    public $conn;

    public function getConnection(){
        $this->conn = null;

        $conn_string = "mysql:host=". $this->host.";dbname=".$this->db.";charset=utf8mb4";
        $this->conn = new PDO($conn_string, $this->user, $this->password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        return $this->conn;
    }

}