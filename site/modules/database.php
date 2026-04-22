<?php 

class Database {
    private $pdo;

    public function __construct(string $dsn, string $username, string $password)
    {
        $retries = 5;

        while ($retries > 0) {
            try {
                $this->pdo = new PDO($dsn, $username, $password);
                break;
            } catch (PDOException $e) {
                $retries--;
                sleep(2);
            }
        }

        if (!$this->pdo) {
            die("Database connection failed");
        }

        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        $this->initialize();
    }
    private function initialize()
    {
        // Проверяем наличие таблицы в MySQL
        $result = $this->pdo->query(
            "SHOW TABLES LIKE 'page'"
        );

        if (!$result->fetch()) {
            $sql = file_get_contents(__DIR__ . "/../../sql/schema.sql");
            $this->pdo->exec($sql);
        }
    }

    public function Execute($sql)
    {
        $this->pdo->exec($sql);
    }

    public function Fetch($sql)
    {
        $result = $this->pdo->query($sql);
        return $result->fetch();
    }

    public function Create($table, $data)
    {
        $columns = implode(", ", array_keys($data));
        $placeholders = ":" . implode(", :", array_keys($data));

        $sql = "INSERT INTO $table ($columns) VALUES ($placeholders)";
        $statement = $this->pdo->prepare($sql);

        $statement->execute($data);
        return $this->pdo->lastInsertId();
    }

    public function Read($table, $id) 
    {
        $sql = "SELECT * FROM $table WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);

        $stmt->execute(['id' => $id]);
        return $stmt->fetch();
    }

    public function Update($table, $id, $data) 
    {
        $set = [];
        foreach ($data as $key => $value) 
        {
            $set[] = "$key = :$key";
        }

        $setString = implode(", ", $set);

        $sql = "UPDATE $table SET $setString WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);

        $data['id'] = $id;
        return $stmt->execute($data);
    }

    public function Delete($table, $id) 
    {
        $sql = "DELETE FROM $table WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);

        return $stmt->execute(['id' => $id]);
    }

    public function Count($table)
    {
        $result = $this->Fetch("SELECT COUNT(*) as count FROM $table");
        return $result["count"];
    }
}