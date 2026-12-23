<?php
/**
 * CRUD del equipo (dueño, colaboradores y desarrollador).
 * Solo accesible para usuarios con permiso equipo.gestionar.
 * La foto puede cargarse desde el escritorio (subida) o por URL.
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();
require_super_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        $action = $_POST['action'] ?? '';

        switch ($action) {
            case 'create':
                $photo = trim((string)($_POST['photo'] ?? ''));
                $up = save_team_photo_upload('photo_file');
                if ($up['error']) {
                    throw new RuntimeException($up['error']);
                }
                if ($up['ok']) {
                    $photo = $up['path'];
                }
                save_team_member([
                    'role'        => $_POST['role'] ?? 'colaborador',
                    'name'        => $_POST['name'] ?? '',
                    'title'       => $_POST['title'] ?? '',
                    'description' => $_POST['description'] ?? '',
                    'photo'       => $photo,
                    'sort_order'  => $_POST['sort_order'] ?? 0,
                ]);
                audit('team.create', (string)($_POST['name'] ?? ''));
                set_flash('success', 'Miembro agregado al equipo.');
                break;

            case 'update':
                $id = (int)($_POST['id'] ?? 0);
                $photo = trim((string)($_POST['photo'] ?? ''));
                $up = save_team_photo_upload('photo_file');
                if ($up['error']) {
                    throw new RuntimeException($up['error']);
                }
                if ($up['ok']) {
                    $photo = $up['path'];
                    $current = Database::query('SELECT photo FROM team_members WHERE id = ?', [$id]);
                    $currentPhoto = $current ? (string)$current[0]['photo'] : '';
                    if (_is_local_team_photo($currentPhoto) && $currentPhoto !== $photo) {
                        @unlink(__DIR__ . '/../' . $currentPhoto);
                    }
                }
                save_team_member([
                    'id'          => $id,
                    'role'        => $_POST['role'] ?? 'colaborador',
                    'name'        => $_POST['name'] ?? '',
                    'title'       => $_POST['title'] ?? '',
                    'description' => $_POST['description'] ?? '',
                    'photo'       => $photo,
                    'sort_order'  => $_POST['sort_order'] ?? 0,
                ]);
                audit('team.update', '#' . $id . ' ' . (string)($_POST['name'] ?? ''));
                set_flash('success', 'Miembro actualizado.');
                break;

            case 'delete':
                $id = (int)($_POST['id'] ?? 0);
                $current = Database::query('SELECT photo FROM team_members WHERE id = ?', [$id]);
                if ($current && _is_local_team_photo((string)$current[0]['photo'])) {
                    @unlink(__DIR__ . '/../' . $current[0]['photo']);
                }
                delete_team_member($id);
                audit('team.delete', '#' . $id);
                set_flash('success', 'Miembro eliminado del equipo.');
                break;

            default:
                set_flash('error', 'Acción de equipo no válida.');
        }
    } catch (RuntimeException $e) {
        set_flash('error', 'Ocurrio un error inesperado.');
    } catch (Exception $e) {
        set_flash('error', 'No se pudo guardar el miembro.');
    }
}

redirect('team.php');

/** Indica si la foto es un archivo subido localmente (en /uploads/team/). */
function _is_local_team_photo($photo)
{
    return is_string($photo) && preg_match('#^uploads/team/[a-z0-9_]+\.[a-z0-9]+$#i', $photo) === 1;
}
