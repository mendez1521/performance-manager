<?php
/** Validación y guardado de los datos públicos de una empresa. */
function save_company_profile(int $companyId, array $input): void {
    $company = Database::row('SELECT id FROM companies WHERE id=?', [$companyId]);
    if (!$company) throw new DomainException('Empresa no encontrada.');
    $fields = [];
    foreach (['name','email','phone','address','country','sector'] as $key) {
        $fields[$key] = trim((string)($input[$key] ?? ''));
    }
    $limits = ['name'=>120,'email'=>150,'phone'=>30,'address'=>255,'country'=>60,'sector'=>80];
    foreach ($limits as $key=>$limit) {
        if (mb_strlen($fields[$key], 'UTF-8') > $limit) throw new DomainException('El campo ' . $key . ' supera el límite permitido.');
    }
    if ($fields['name'] === '') throw new DomainException('Escribe el nombre de la empresa.');
    if ($fields['email'] !== '' && !filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) throw new DomainException('El correo de la empresa no es válido.');
    Database::execute('UPDATE companies SET name=?, email=?, phone=?, address=?, country=?, sector=? WHERE id=?', [
        $fields['name'], $fields['email'] ?: null, $fields['phone'] ?: null,
        $fields['address'] ?: null, $fields['country'] ?: null, $fields['sector'] ?: null, $companyId,
    ]);
    audit('company.profile.update', 'empresa #' . $companyId);
}
