<?php
if (!function_exists('pm_department_label')) {
    function pm_department_label(string $name, string $lang): string {
        $lower = static fn($text) => function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
        static $departmentLookup = null;
        if ($departmentLookup === null) {
            $departmentLabels = [
                ['Dirección','Management','Direction'],
                ['Finanzas','Finance','Finances'],
                ['General','General','Général'],
                ['IT','IT','Informatique'],
                ['Marketing','Marketing','Marketing'],
                ['Operaciones','Operations','Opérations'],
                ['RRHH','HR','RH','Recursos Humanos','Human Resources','Ressources humaines','RR. HH.'],
                ['Soporte','Support','Assistance'],
                ['Ventas','Sales','Ventes'],
                ['Compras','Procurement','Achats'],
                ['Administración','Administration','Administration'],
                ['Tecnología','Technology','Technologie'],
                ['Contabilidad','Accounting','Comptabilité'],
                ['Logística','Logistics','Logistique'],
                ['Producción','Production','Production'],
                ['Calidad','Quality','Qualité'],
                ['Servicio al cliente','Customer service','Service client'],
                ['Sin departamento','No department','Sans département'],
            ];
            $departmentLookup = [];
            foreach ($departmentLabels as $labels) {
                foreach ($labels as $alias) {
                    $departmentLookup[$lower($alias)] = array_combine(['es','en','fr'], array_slice($labels, 0, 3));
                }
            }
        }
        return $departmentLookup[$lower(trim($name))][$lang] ?? $name;
    }
}
if (!function_exists('pm_department_attrs')) {
    function pm_department_attrs(?string $name): string {
        if (!$name) return '';
        $labels = [$name];
        foreach (['es','en','fr'] as $lang) {
            $labels[] = implode(' · ', array_map(static fn($part) => pm_department_label($part, $lang), explode(' · ', $name)));
        }
        return ' data-department-labels="' . e(json_encode($labels, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) . '"';
    }
}
