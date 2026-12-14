<?php

class Model
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function create(string $table, array $data): string|false
    {
        if ($data === []) {
            throw new InvalidArgumentException('Insert data cannot be empty.');
        }

        $this->assertIdentifier($table);
        $columns = array_keys($data);
        foreach ($columns as $column) {
            $this->assertIdentifier($column);
        }

        $placeholders = [];
        $parameters = [];
        foreach ($data as $column => $value) {
            $placeholder = ':value_' . count($parameters);
            $placeholders[] = $placeholder;
            $parameters[$placeholder] = $value;
        }

        $sql = sprintf('INSERT INTO `%s` (`%s`) VALUES (%s)',
            $table,
            implode('`, `', $columns),
            implode(', ', $placeholders)
        );

        if (!$this->db->prepare($sql)->execute($parameters)) {
            return false;
        }

        return $this->db->lastInsertId();
    }

    public function updateData(string $table, array $criteria, array $data): bool
    {
        if ($data === [] || $criteria === []) {
            throw new InvalidArgumentException('Update data and criteria cannot be empty.');
        }

        $this->assertIdentifier($table);
        $setParts = [];
        $parameters = [];

        foreach ($data as $column => $value) {
            $this->assertIdentifier($column);
            $placeholder = ':set_' . count($parameters);
            $setParts[] = sprintf('`%s` = %s', $column, $placeholder);
            $parameters[$placeholder] = $value;
        }

        $where = $this->buildWhere($criteria, $parameters);
        $sql = sprintf('UPDATE `%s` SET %s WHERE %s', $table, implode(', ', $setParts), $where);

        return $this->db->prepare($sql)->execute($parameters);
    }

    public function deleteData(string $table, array $criteria): bool
    {
        if ($criteria === []) {
            throw new InvalidArgumentException('Delete criteria cannot be empty.');
        }

        $this->assertIdentifier($table);
        $parameters = [];
        $where = $this->buildWhere($criteria, $parameters);
        $sql = sprintf('DELETE FROM `%s` WHERE %s', $table, $where);

        return $this->db->prepare($sql)->execute($parameters);
    }

    public function getList(
        string $table,
        array $criteria = [],
        array $columns = ['*'],
        array $orderBy = []
    ): array {
        $this->assertIdentifier($table);
        $selectedColumns = $this->prepareColumns($columns);
        $parameters = [];
        $where = $criteria === [] ? '' : ' WHERE ' . $this->buildWhere($criteria, $parameters);

        $order = [];
        foreach ($orderBy as $column => $direction) {
            $this->assertIdentifier($column);
            $direction = strtoupper($direction);
            if (!in_array($direction, ['ASC', 'DESC'], true)) {
                throw new InvalidArgumentException('Order direction must be ASC or DESC.');
            }
            $order[] = sprintf('`%s` %s', $column, $direction);
        }
        $orderClause = $order === [] ? '' : ' ORDER BY ' . implode(', ', $order);

        $sql = sprintf(
            'SELECT %s FROM `%s`%s%s',
            $selectedColumns,
            $table,
            $where,
            $orderClause
        );

        $statement = $this->db->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    
    public function getOne(string $table, array $criteria, array $columns = ['*']): ?array
    {
        if ($criteria === []) {
            throw new InvalidArgumentException('Select criteria cannot be empty.');
        }

        $this->assertIdentifier($table);
        $selectedColumns = $this->prepareColumns($columns);
        $parameters = [];
        $where = $this->buildWhere($criteria, $parameters);
        $sql = sprintf('SELECT %s FROM `%s` WHERE %s LIMIT 1', $selectedColumns, $table, $where);
        $statement = $this->db->prepare($sql);
        $statement->execute($parameters);
        $result = $statement->fetch(PDO::FETCH_ASSOC);

        return $result === false ? null : $result;
    }

    public function getRequete(string $sql, array $params = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getRequeteOne(string $sql, array $params = []): ?array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        $result = $statement->fetch(PDO::FETCH_ASSOC);

        return $result === false ? null : $result;
    }

    public function exists(string $table, array $criteria): bool
    {
        if ($criteria === []) {
            throw new InvalidArgumentException('Existence criteria cannot be empty.');
        }

        $this->assertIdentifier($table);
        $parameters = [];
        $where = $this->buildWhere($criteria, $parameters);
        $statement = $this->db->prepare(
            sprintf('SELECT 1 FROM `%s` WHERE %s LIMIT 1', $table, $where)
        );
        $statement->execute($parameters);

        return $statement->fetchColumn() !== false;
    }

    private function buildWhere(array $criteria, array &$parameters): string
    {
        $parts = [];
        foreach ($criteria as $column => $value) {
            $this->assertIdentifier($column);
            $placeholder = ':where_' . count($parameters);
            $parts[] = sprintf('`%s` = %s', $column, $placeholder);
            $parameters[$placeholder] = $value;
        }

        return implode(' AND ', $parts);
    }

    private function prepareColumns(array $columns): string
    {
        if ($columns === []) {
            throw new InvalidArgumentException('At least one column must be selected.');
        }

        foreach ($columns as $column) {
            if ($column !== '*') {
                $this->assertIdentifier($column);
            }
        }

        return implode(', ', array_map(
            static fn(string $column): string => $column === '*' ? '*' : '`' . $column . '`',
            $columns
        ));
    }

    private function assertIdentifier(string $identifier): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
            throw new InvalidArgumentException('Invalid SQL identifier.');
        }
    }
}
