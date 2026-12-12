<?php
declare(strict_types=1);

require_once __DIR__ . '/PermissionService.php';

final class LaboratoryBloodEntryService
{
    private const RESULT_VALUES = ['Not Done', 'Negative', 'Positive', 'Non-Reactive', 'Reactive', 'Compatible', 'Incompatible'];

    public function __construct(private PDO $pdo, private PermissionService $permissions)
    {
    }

    public function list(array $filters = []): array
    {
        $where = [];
        $params = [];
        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') {
            $where[] = '(pack_number LIKE :search OR blood_group LIKE :search OR donor_source LIKE :search OR notes LIKE :search)';
            $params[':search'] = '%' . $search . '%';
        }
        $sql = 'SELECT be.*, CONCAT(u.first_name, " ", u.last_name) AS recorded_by_name,
                       CONCAT(uu.first_name, " ", uu.last_name) AS updated_by_name
                FROM laboratory_blood_entries be
                INNER JOIN users u ON u.id = be.recorded_by
                LEFT JOIN users uu ON uu.id = be.updated_by';
        if ($where !== []) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY be.created_at DESC, be.id DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function get(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT be.*, CONCAT(u.first_name, " ", u.last_name) AS recorded_by_name FROM laboratory_blood_entries be INNER JOIN users u ON u.id=be.recorded_by WHERE be.id=:id LIMIT 1');
        $stmt->execute([':id' => $id]);
        return ($row = $stmt->fetch(PDO::FETCH_ASSOC)) ?: null;
    }

    public function create(array $data, array $user): array { return $this->save($data, $user, 0); }
    public function update(int $id, array $data, array $user): array { return $this->save($data, $user, $id); }

    private function save(array $data, array $user, int $id): array
    {
        $pack = trim((string)($data['pack_number'] ?? ''));
        $group = trim((string)($data['blood_group'] ?? ''));
        $source = trim((string)($data['donor_source'] ?? ''));
        $collection = trim((string)($data['collection_date'] ?? ''));
        $expiry = trim((string)($data['expiry_date'] ?? ''));
        $quantity = (float)($data['quantity'] ?? 0);
        $errors = [];
        if ($pack === '') $errors[] = 'Pack number is required.';
        if ($group === '') $errors[] = 'Blood group is required.';
        if ($source === '') $errors[] = 'Donor/source is required.';
        foreach (['collection date' => $collection, 'expiry date' => $expiry] as $label => $date) {
            $parsed = DateTime::createFromFormat('Y-m-d', $date);
            if (!$parsed || $parsed->format('Y-m-d') !== $date) $errors[] = ucfirst($label) . ' is invalid.';
        }
        if ($quantity <= 0) $errors[] = 'Quantity must be greater than zero.';
        foreach (['hiv_result','hepatitis_b_result','hepatitis_c_result','syphilis_result','malaria_result','crossmatch_result'] as $field) {
            if (!in_array((string)($data[$field] ?? 'Not Done'), self::RESULT_VALUES, true)) $errors[] = 'Invalid test result selected.';
        }
        if ($errors !== []) return ['success' => false, 'errors' => $errors];
        try {
            if ($id > 0) {
                $stmt = $this->pdo->prepare('UPDATE laboratory_blood_entries SET pack_number=:pack,blood_group=:group_name,donor_source=:source,collection_date=:collection_date,expiry_date=:expiry_date,quantity=:quantity,hiv_result=:hiv,hepatitis_b_result=:hbv,hepatitis_c_result=:hcv,syphilis_result=:syphilis,malaria_result=:malaria,crossmatch_result=:crossmatch,notes=:notes,updated_by=:user,updated_at=NOW() WHERE id=:id');
                $params = $this->params($data, $user, $pack, $group, $source, $collection, $expiry, $quantity) + [':id' => $id];
                $stmt->execute($params);
                return ['success' => true, 'id' => $id, 'errors' => []];
            }
            $stmt = $this->pdo->prepare('INSERT INTO laboratory_blood_entries (pack_number,blood_group,donor_source,collection_date,expiry_date,quantity,hiv_result,hepatitis_b_result,hepatitis_c_result,syphilis_result,malaria_result,crossmatch_result,notes,recorded_by) VALUES (:pack,:group_name,:source,:collection_date,:expiry_date,:quantity,:hiv,:hbv,:hcv,:syphilis,:malaria,:crossmatch,:notes,:user)');
            $stmt->execute($this->params($data, $user, $pack, $group, $source, $collection, $expiry, $quantity));
            return ['success' => true, 'id' => (int)$this->pdo->lastInsertId(), 'errors' => []];
        } catch (PDOException $e) {
            return ['success' => false, 'errors' => $e->errorInfo[1] === 1062 ? ['That pack number already exists.'] : ['Unable to save blood entry.']];
        }
    }

    private function params(array $data, array $user, string $pack, string $group, string $source, string $collection, string $expiry, float $quantity): array
    {
        return [':pack'=>$pack, ':group_name'=>$group, ':source'=>$source, ':collection_date'=>$collection, ':expiry_date'=>$expiry, ':quantity'=>number_format($quantity,2,'.',''), ':hiv'=>(string)($data['hiv_result']??'Not Done'), ':hbv'=>(string)($data['hepatitis_b_result']??'Not Done'), ':hcv'=>(string)($data['hepatitis_c_result']??'Not Done'), ':syphilis'=>(string)($data['syphilis_result']??'Not Done'), ':malaria'=>(string)($data['malaria_result']??'Not Done'), ':crossmatch'=>(string)($data['crossmatch_result']??'Not Done'), ':notes'=>trim((string)($data['notes']??'')) ?: null, ':user'=>(int)$user['id']];
    }
}
