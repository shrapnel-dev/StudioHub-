<?php
/**
 * StudioHub — 2.0 Catalogue Management (DFD process)
 * Inputs: catalogue data (studios, packages, specialties, photographers, equipment)
 * Process: CRUD with validation + audit
 * Outputs: catalogue records
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

/** Generic catalog definitions — table, id field, editable fields */
function catalog_def(string $entity): ?array
{
    return [
        'studios' => [
            'table' => 'STUDIO', 'id' => 'StudioID', 'label' => 'الاستوديوهات',
            'fields' => [
                'StudioName' => ['label' => 'اسم الاستوديو', 'type' => 'text', 'required' => true],
                'Category' => ['label' => 'الفئة', 'type' => 'enum', 'options' => ['Portrait' => 'بورتريه', 'Video' => 'فيديو / كروما', 'Product' => 'منتجات'], 'required' => true],
                'AreaSqM' => ['label' => 'المساحة (م²)', 'type' => 'number'],
                'HourlyRate' => ['label' => 'السعر بالساعة', 'type' => 'number', 'required' => true],
                'Status' => ['label' => 'الحالة', 'type' => 'enum', 'options' => ['Available' => 'متاح', 'Maintenance' => 'صيانة'], 'required' => true],
            ],
        ],
        'packages' => [
            'table' => 'PACKAGE', 'id' => 'PackageID', 'label' => 'الباقات',
            'fields' => [
                'PackageName' => ['label' => 'اسم الباقة', 'type' => 'text', 'required' => true],
                'DurationHours' => ['label' => 'المدة (ساعات)', 'type' => 'number', 'required' => true],
                'EditedPhotosCount' => ['label' => 'عدد الصور المعدلة', 'type' => 'number'],
                'BasePrice' => ['label' => 'السعر الأساسي', 'type' => 'number', 'required' => true],
                'IsActive' => ['label' => 'نشط', 'type' => 'checkbox'],
            ],
        ],
        'specialties' => [
            'table' => 'SPECIALTY', 'id' => 'SpecialtyID', 'label' => 'التخصصات',
            'fields' => [
                'SpecialtyTitle' => ['label' => 'عنوان التخصص', 'type' => 'text', 'required' => true],
                'Description' => ['label' => 'الوصف', 'type' => 'textarea'],
            ],
        ],
        'photographers' => [
            'table' => 'PHOTOGRAPHER', 'id' => 'PhotographerID', 'label' => 'المصورون',
            'fields' => [
                'FullName' => ['label' => 'الاسم الكامل', 'type' => 'text', 'required' => true],
                'SpecialtyID' => ['label' => 'التخصص', 'type' => 'fk', 'fkTable' => 'SPECIALTY', 'fkId' => 'SpecialtyID', 'fkLabel' => 'SpecialtyTitle'],
                'ExperienceYears' => ['label' => 'سنوات الخبرة', 'type' => 'number'],
                'HourlyRate' => ['label' => 'السعر بالساعة', 'type' => 'number', 'required' => true],
                'Status' => ['label' => 'الحالة', 'type' => 'enum', 'options' => ['Active' => 'نشط', 'Inactive' => 'غير نشط']],
            ],
        ],
        'equipment' => [
            'table' => 'EQUIPMENT', 'id' => 'EquipmentID', 'label' => 'المعدات',
            'fields' => [
                'ItemName' => ['label' => 'اسم المعدة', 'type' => 'text', 'required' => true],
                'Category' => ['label' => 'الفئة', 'type' => 'enum', 'options' => ['Lighting' => 'إضاءة', 'Lens' => 'عدسات', 'Backdrop' => 'خلفيات'], 'required' => true],
                'TotalQty' => ['label' => 'الكمية الإجمالية', 'type' => 'number', 'required' => true],
                'DailyRate' => ['label' => 'السعر اليومي', 'type' => 'number', 'required' => true],
                'ConditionStatus' => ['label' => 'حالة المعدة', 'type' => 'text'],
            ],
        ],
    ][$entity] ?? null;
}

function catalog_save(string $entity, ?int $id, array $input, int $actorId): array
{
    $def = catalog_def($entity);
    if (!$def) return ['ok' => false, 'error' => 'كيان غير معروف'];

    $data = [];
    foreach ($def['fields'] as $field => $f) {
        $type = $f['type'];
        if ($type === 'checkbox') {
            $data[$field] = !empty($input[$field]) ? 1 : 0;
        } elseif ($type === 'number') {
            $data[$field] = isset($input[$field]) && $input[$field] !== '' ? (float) $input[$field] : null;
        } else {
            $data[$field] = trim((string) ($input[$field] ?? ''));
            if ($data[$field] === '') $data[$field] = null;
        }
        if (!empty($f['required']) && $data[$field] === null) {
            return ['ok' => false, 'error' => 'حقل "' . $f['label'] . '" مطلوب'];
        }
    }

    $cols = array_keys($data);
    try {
        if ($id) {
            $sets = implode(', ', array_map(fn($c) => "$c = ?", $cols));
            db_exec("UPDATE {$def['table']} SET $sets WHERE {$def['id']} = ?",
                [...array_values($data), $id]);
            audit_log($actorId, 'CATALOG_UPDATED', $def['table'], (string) $id);
        } else {
            $id = db_insert(
                "INSERT INTO {$def['table']} (" . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')',
                array_values($data)
            );
            audit_log($actorId, 'CATALOG_CREATED', $def['table'], (string) $id);
        }
        return ['ok' => true, 'id' => $id];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function catalog_delete(string $entity, int $id, int $actorId): array
{
    $def = catalog_def($entity);
    if (!$def) return ['ok' => false, 'error' => 'كيان غير معروف'];
    try {
        db_exec("DELETE FROM {$def['table']} WHERE {$def['id']} = ?", [$id]);
        audit_log($actorId, 'CATALOG_DELETED', $def['table'], (string) $id);
        return ['ok' => true];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'لا يمكن الحذف لوجود سجلات مرتبطة: ' . $e->getMessage()];
    }
}
