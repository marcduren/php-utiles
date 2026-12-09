<?php

/**
 * Auteur original : Marc Duren
 * Optimisation et corrections : ChatGPT
 *
 * Couche d'abstraction SQL MySQLi
 */

class sqlCmd
{
    public $m_fields = array();
    public $m_values = array();
    public $m_type = array();
    protected $m_command = "";
    protected $m_params = array();
    protected $m_param_types = "";
    protected $m_is_prepared = array();
    // Paramètres préparés de la condition (WHERE) de MakeUpdateQuery, placés après ceux du SET.
    protected $m_where_params = array();
    protected $m_where_types = "";
    // false après MakeDeleteQuery : les champs ajoutés (Add, AddP) ne font pas partie de la requête.
    protected $m_uses_fields = true;

    /**
     * Formate une valeur SQL selon son type.
     *
     * s = string
     * n = numeric
     * d = date
     * l = litteral SQL
     * b = boolean
     */
    protected function formated($n)
    {
        $v = $this->m_values[$n];
        $t = $this->m_type[$n];
        switch ($t) {
            case "n":
                $v = str_replace(["\\'", "'"], "", (string)$v);
                if ($v === "" || $v === "NaN" || !is_numeric(str_replace(',', '.', $v))) {
                    return "null";
                }
                return str_replace(',', '.', $v);
            case "d":
                $v = str_replace(["\\'", "'"], "", (string)$v);
                return $v === "" ? "null" : "'" . $v . "'";
            case "b":
                $v = str_replace(["\\'", "'"], "", (string)$v);

                if ($v === "") {
                    return "null";
                }

                return in_array(
                    strtolower($v),
                    ["t", "oui", "on", "true", "1"],
                    true
                ) ? "TRUE" : "FALSE";
            case "l":
                return $v;
        }
        return "'" . str_replace("'", "''", str_replace("\\'", "'", $v)) . "'";
    }

    public function Add($tuple, $valeur, $type = "")
    {
        $this->m_fields[] = $tuple;
        $this->m_values[] = $valeur;
        if ($type == "") { //auto
            $this->m_type[] = is_numeric($valeur) ? "n" : "s";
        } else {
            $this->m_type[] = $type;
        }
        $this->m_is_prepared[] = false;
        return count($this->m_type) - 1;
    }

    public function AddNull($tuple)
    {
        $this->m_fields[] = $tuple;
        $this->m_values[] = "null";
        $this->m_type[] = "l";
        $this->m_is_prepared[] = false;
        return count($this->m_type) - 1;
    }
    /**
     * Ajoute un champ destiné à une requête préparée.
     *
     * Types :
     * s = string
     * i = integer
     * d = double
     * b = blob
     */
    public function AddP($tuple, $valeur, $type = "s") // Ajoute un champ préparé
    {
        $allowed = ["s", "i", "d", "b"];

        if (!in_array($type, $allowed, true)) {
            throw new InvalidArgumentException("Type SQL invalide : " . $type);
        }

        $this->m_fields[] = $tuple;
        $this->m_values[] = $valeur;
        $this->m_type[] = $type;
        $this->m_is_prepared[] = true;

        return count($this->m_type) - 1;
    }
    public function GetParams()
    {
        $params = array();

        foreach ($this->m_values as $n => $value) {
            if ($this->m_uses_fields && $this->m_is_prepared[$n]) {
                $params[] = $value;
            }
        }
        // Les "?" de la condition suivent ceux du SET dans la requête.
        return array_merge($params, $this->m_where_params);
    }
    public function GetParamTypes()
    {
        $types = "";

        foreach ($this->m_type as $n => $type) {
            if ($this->m_uses_fields && $this->m_is_prepared[$n]) {
                $types .= $type;
            }
        }

        return $types . $this->m_where_types;
    }
    public function IsPrepared()
    {
        return ($this->m_uses_fields && in_array(true, $this->m_is_prepared, true))
            || !empty($this->m_where_params);
    }

    /**
     * Enregistre les paramètres préparés d'une condition (WHERE), après vérification.
     * Sans paramètres, la condition est utilisée telle quelle.
     */
    protected function setWhere($sqlwhere, array $whereParams, $whereTypes)
    {
        $whereParams = array_values($whereParams);
        if ($whereTypes === null) {
            $whereTypes = str_repeat("s", count($whereParams));
        }
        if (strlen($whereTypes) !== count($whereParams)) {
            throw new InvalidArgumentException("Nombre de types différent du nombre de paramètres de la condition");
        }
        if ($whereTypes !== "" && !preg_match('/^[sidb]+$/', $whereTypes)) {
            throw new InvalidArgumentException("Type SQL invalide dans la condition : " . $whereTypes);
        }
        // Vérifié seulement en mode préparé : une ancienne condition peut contenir un "?" littéral.
        if (!empty($whereParams) && substr_count($sqlwhere, "?") !== count($whereParams)) {
            throw new InvalidArgumentException("Nombre de \"?\" différent du nombre de paramètres de la condition");
        }
        $this->m_where_params = $whereParams;
        $this->m_where_types = $whereTypes;
    }

    /**
     * Construit la requête UPDATE.
     *
     * La condition peut contenir des "?", remplis par $whereParams (requête préparée) :
     *   $cmd->MakeUpdateQuery("stk_emplacement", "emp_code = ?", [$code]);
     *   $cmd->MakeUpdateQuery("t", "id = ? AND jour >= ?", [$id, $jour], "is");
     * Sans $whereParams, la condition est utilisée telle quelle (ancien fonctionnement).
     *
     * @param string      $table
     * @param string      $sqlwhere    Condition, avec des "?" pour les valeurs préparées
     * @param array       $whereParams Valeurs des "?" de la condition, dans l'ordre
     * @param string|null $whereTypes  Types ("s", "i", "d", "b"), un par valeur ; par défaut tout en "s"
     */
    public function MakeUpdateQuery($table, $sqlwhere, array $whereParams = array(), $whereTypes = null)
    {
        $this->setWhere($sqlwhere, $whereParams, $whereTypes);
        $this->m_uses_fields = true;

        $sets = array();
        foreach ($this->m_fields as $n => $field) {
            $value = $this->m_is_prepared[$n]
                ? "?"
                : $this->formated($n);

            $sets[] = $field . "=" . $value;
        }

        $this->m_command = "UPDATE " . $table . " SET \n" . implode(",\n", $sets) . " WHERE " . $sqlwhere;
        return $this->m_command;
    }

    /**
     * Construit la requête DELETE. Les champs ajoutés (Add, AddP) sont ignorés.
     *
     *   $cmd->MakeDeleteQuery("stk_emplacement", "emp_code = ?", [$code]);
     *   $cmd->MakeDeleteQuery("t", "id = 5");   // condition telle quelle
     *
     * La condition est obligatoire : un DELETE sans WHERE viderait la table.
     *
     * @param string      $table
     * @param string      $sqlwhere    Condition, avec des "?" pour les valeurs préparées
     * @param array       $whereParams Valeurs des "?" de la condition, dans l'ordre
     * @param string|null $whereTypes  Types ("s", "i", "d", "b"), un par valeur ; par défaut tout en "s"
     */
    public function MakeDeleteQuery($table, $sqlwhere, array $whereParams = array(), $whereTypes = null)
    {
        if (trim((string)$sqlwhere) === "") {
            throw new InvalidArgumentException("Condition obligatoire pour un DELETE");
        }
        $this->setWhere($sqlwhere, $whereParams, $whereTypes);
        $this->m_uses_fields = false;

        $this->m_command = "DELETE FROM " . $table . " WHERE " . $sqlwhere;
        return $this->m_command;
    }

    public function MakeInsertQuery($table)
    {
        $this->m_uses_fields = true;
        // Pas de condition dans un INSERT : on oublie celle d'un éventuel UPDATE précédent.
        $this->m_where_params = array();
        $this->m_where_types = "";

        $values = array();
        for ($n = 0; $n < count($this->m_values); $n++) {
            $values[] = $this->m_is_prepared[$n]
                ? "?"
                : $this->formated($n);
        }
        $this->m_command = "INSERT INTO $table (\n" . implode(",", $this->m_fields)
            . ") VALUES (" . implode(",", $values) . ")\n";
        return $this->m_command;
    }

    public function Clear()
    {
        $this->m_fields = array();
        $this->m_values = array();
        $this->m_type = array();
        $this->m_command = "";
        $this->m_is_prepared = array();
        $this->m_params = array();
        $this->m_param_types = "";
        $this->m_where_params = array();
        $this->m_where_types = "";
        $this->m_uses_fields = true;
    }

    public function GetSQL()
    {
        return $this->m_command;
    }
}

interface sqlResult
{
    public function sql_num_rows();
    public function sql_fetch_array($r = null);
    public function sql_fetch_assoc($r = null);
    public function sql_fetch_all();
    public function sql_num_fields();
    public function sql_free_result();
}

interface sqlInterface
{
    public function sql_connect($host, $user, $password, $database);
    public function sql_error();
    public function sql_close();
    /**
     * Exécute une requête, préparée ou non.
     *
     * @param string      $query  SQL, avec des "?" pour les paramètres préparés
     * @param array       $params Valeurs des paramètres, dans l'ordre des "?"
     * @param string|null $types  Types ("s", "i", "d", "b"), un par valeur, ex. "sis" ; par défaut tout en "s"
     * @return mysqli_result|bool Résultat pour un SELECT, true pour une écriture, false en cas d'échec
     */
    public function sql_query(string $query, array $params = array(), ?string $types = null);
    public function sql_query_cmd(sqlcmd $cmd);
    public function sql_result($query); //return sqlResult
    public function sql_num_rows($result);
    public function sql_fetch_array($result, $r = null);
    public function sql_fetch_assoc($result, $r = null);
    public function sql_fetch_result($result, $r, $field);
    public function sql_fetch_all($result);
    public function sql_num_fields($result);
    public function sql_free_result($result);
    public function sql_start_transaction();
    public function sql_commit();
    public function sql_rollback();
    public function sql_insert_id();
}

class mysqlResult implements sqlResult
{
    public $dbResult = null;

    public function __construct($r)
    {
        $this->dbResult = $r;
    }

    public function sql_num_rows()
    {
        return mysqli_num_rows($this->dbResult);
    }

    public function sql_fetch_array($r = null)
    {
        if (!is_null($r)) {
            mysqli_data_seek($this->dbResult, $r);
        }
        return mysqli_fetch_array($this->dbResult);
    }

    public function sql_fetch_assoc($r = null)
    {
        if (!is_null($r)) {
            mysqli_data_seek($this->dbResult, $r);
        }
        return mysqli_fetch_assoc($this->dbResult);
    }
    public function sql_fetch_all()
    {
        return mysqli_fetch_all($this->dbResult, MYSQLI_ASSOC);
    }

    public function sql_num_fields()
    {
        return mysqli_num_fields($this->dbResult);
    }

    public function sql_free_result()
    {
        if ($this->dbResult !== null) {
            mysqli_free_result($this->dbResult);
            $this->dbResult = null;
        }
    }
}

class interface_mysql implements sqlInterface
{
    public $dbLink = null;

    public function sql_connect($host, $user, $password, $database)
    {
        // Depuis PHP 8.1, mysqli lève des exceptions par défaut : on revient
        // aux retours false attendus par cette classe (cf. sql_error()).
        mysqli_report(MYSQLI_REPORT_OFF);

        $this->dbLink = mysqli_connect($host, $user, $password, $database);
        if ($this->dbLink) {
            mysqli_set_charset($this->dbLink, "utf8");
        }
        return $this->dbLink;
    }

    public function sql_error()
    {
        return mysqli_error($this->dbLink);
    }

    public function sql_close()
    {
        if ($this->dbLink) {
            mysqli_close($this->dbLink);
        }
        $this->dbLink = null;
    }

    public function sql_query($query, array $params = array(), $types = null)
    {
        if (!$this->dbLink) {
            return false;
        }

        $params = array_values($params);
        if ($types === null) {
            $types = str_repeat("s", count($params));
        }

        // Ancien fonctionnement : requête classique.
        if ($types === "" && empty($params)) {
            return mysqli_query($this->dbLink, $query);
        }

        // Vérification des paramètres.
        if (strlen($types) !== count($params)) {
            return false;
        }

        $stmt = mysqli_prepare($this->dbLink, $query);

        if (!$stmt) {
            return false;
        }

        if (!empty($params)) {
            $bindParams = array();
            foreach ($params as $n => &$value) {
                $bindParams[$n] = &$value;
            }
            unset($value);
            if (!mysqli_stmt_bind_param(
                $stmt,
                $types,
                ...$bindParams
            )) {
                mysqli_stmt_close($stmt);
                return false;
            }
        }

        if (!mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            return false;
        }

        // Requête retournant des résultats.
        if ($stmt->field_count > 0) {
            $result = mysqli_stmt_get_result($stmt);

            if ($result === false) {
                mysqli_stmt_close($stmt);
                return false;
            }

            mysqli_stmt_close($stmt);

            return $result;
        }

        mysqli_stmt_close($stmt);

        return true;
    }

    public function sql_result($query)
    {
        $r = mysqli_query($this->dbLink, $query);
        if ($r) {
            return new mysqlResult(($r));
        } else {
            return false;
        }
    }

    public function sql_num_rows($result)
    {
        return mysqli_num_rows($result);
    }

    public function sql_fetch_array($result, $r = null)
    {
        if (!is_null($r)) {
            mysqli_data_seek($result, $r);
        }
        return mysqli_fetch_array($result);
    }

    public function sql_fetch_assoc($result, $r = null)
    {
        if (!is_null($r)) {
            mysqli_data_seek($result, $r);
        }
        return mysqli_fetch_assoc($result);
    }
    public function sql_fetch_result($result, $r, $field)
    {
        if (!is_null($r)) {
            mysqli_data_seek($result, $r);
        }
        return mysqli_fetch_array($result)[$field];
    }

    public function sql_fetch_all($result)
    {
        return mysqli_fetch_all($result, MYSQLI_ASSOC);
    }

    public function sql_num_fields($result)
    {
        return mysqli_num_fields($result);
    }

    public function sql_free_result($result)
    {
        mysqli_free_result($result);
    }

    public function sql_start_transaction()
    {
        return mysqli_begin_transaction($this->dbLink);
    }

    public function sql_commit()
    {
        return mysqli_commit($this->dbLink);
    }

    public function sql_rollback()
    {
        return mysqli_rollback($this->dbLink);
    }

    public function sql_insert_id()
    {
        return mysqli_insert_id($this->dbLink);
    }
    public function sql_query_cmd(sqlcmd $cmd)
    {
        return $this->sql_query(
            $cmd->GetSQL(),
            $cmd->GetParams(),
            $cmd->GetParamTypes()
        );
    }
}
