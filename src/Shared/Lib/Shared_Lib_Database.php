<?php

class Shared_Lib_Database {
    var $objects = array();

    function set($key, $config = array()) {
        $object = new Shared_Lib_Database_Obj;
        $object->config = $config;
        $this->objects[$key] = $object;
    }

    function get($key) {
        return $this->objects[$key];
    }
}

class Shared_Lib_Database_Obj {
    var $conn, $config = array();

    function connect() {
        if (!isset($this->conn)) {
            $dsn = isset($this->config['dsn']) ? $this->config['dsn'] : '';
            $user = isset($this->config['user']) ? $this->config['user'] : '';
            $pass = isset($this->config['pass']) ? $this->config['pass'] : '';
            $exec = isset($this->config['exec']) ? $this->config['exec'] : '';
            $timeout = isset($this->config['timeout']) ? (int) $this->config['timeout'] : 5;
            $error = isset($this->config['error']) ? $this->config['error'] : 'exception';

            $errors = array(
                'silent'    => PDO::ERRMODE_SILENT,
                'warning'   => PDO::ERRMODE_WARNING,
                'exception' => PDO::ERRMODE_EXCEPTION,
            );

            $this->conn = new PDO($dsn, $user, $pass, array(
                PDO::ATTR_TIMEOUT => $timeout,
                PDO::ATTR_ERRMODE => isset($errors[$error]) ? $errors[$error] : PDO::ERRMODE_EXCEPTION,
            ));

            if ($exec) {
                $this->execute($exec);
            }
        }
        return $this->conn;
    }

    function disconnect() {
        if (isset($this->conn)) {
            $this->conn = null;
        }
    }

    function hasConnection() {
        return isset($this->conn);
    }

    // Database operations

    function begin() {
        $this->connect();
        return $this->conn->beginTransaction();
    }

    function commit() {
        $this->connect();
        return $this->conn->commit();
    }

    function rollback() {
        $this->connect();
        return $this->conn->rollBack();
    }

    function lastInsertId($seq = null) {
        $this->connect();
        return $this->conn->lastInsertId($seq);
    }

    function execute($query) {
        $this->connect();
        return $this->conn->exec($query);
    }

    function stmt($query, $param) {
        $this->connect();
        $stmt = $this->conn->prepare($query);

        if (!$stmt) {
            return false;
        }

        $typeMap = array(
            'boolean' => PDO::PARAM_BOOL,
            'integer' => PDO::PARAM_INT,
            'null' => PDO::PARAM_NULL,
            'resource' => PDO::PARAM_LOB,
        );

        $i = 1;

        foreach ($param as $value) {
            $type = strtolower(gettype($value));
            $type = isset($typeMap[$type]) ? $typeMap[$type] : PDO::PARAM_STR;
            $stmt->bindValue($i++, $value, $type);
        }

        if (!$stmt->execute()) {
            return false;
        }

        return $stmt;
    }

    function fetch($stmt) {
        return $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
    }

    function fetchAll($stmt) {
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : false;
    }
}
?>
