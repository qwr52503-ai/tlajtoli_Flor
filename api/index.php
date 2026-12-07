<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/../config/db.php';

class Api {
    private PDO $db;
    private array $in;
    // tabla => [llave primaria, columnas editables]  (lista blanca para el panel admin)
    private const T = [
        'niveles' => ['id_nivel', ['nombre_nivel','orden','descripcion']],
        'unidades' => ['id_unidad', ['nivel_id','titulo_unidad','numero_orden']],
        'lecciones' => ['id_leccion', ['unidad_id','titulo','contenido_teorico','orden']],
        'vocabulario' => ['id_vocabulario', ['termino_nahuatl','traduccion_espanol','categoria_gramatical','imgreferencia']],
        'leccion_vocabulario' => ['id_leccion_vocabulario', ['leccion_id','vocabulario_id']],
        'insignias' => ['id_insignia', ['nombre_insignia','descripcion','icono_url']],
    ];

    public function __construct() {
        $this->db = Database::get();
        $this->in = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    }
    public function run(): void {
        $a = $_GET['action'] ?? '';
        try {
            if (!method_exists($this, "a_$a")) throw new Exception('Acción inválida');
            if (str_starts_with($a, 'admin') && ($_SESSION['rol'] ?? '') !== 'admin') { http_response_code(403); throw new Exception('Solo administradores'); }
            echo json_encode($this->{"a_$a"}(), JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            if (http_response_code() < 400) http_response_code(400);
            echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }
    private function q(string $sql, array $p = []): PDOStatement { $s = $this->db->prepare($sql); $s->execute($p); return $s; }
    private function uid(): int { if (empty($_SESSION['uid'])) throw new Exception('Inicia sesión'); return (int)$_SESSION['uid']; }
    private function loginAs(array $u): array {
        $_SESSION['uid'] = (int)$u['id_usuario']; $_SESSION['rol'] = $u['rol'];
        return ['user' => ['id' => (int)$u['id_usuario'], 'nombre' => $u['nombre'], 'rol' => $u['rol']]];
    }

    /* ---------- Autenticación ---------- */
    public function a_me() {
        if (empty($_SESSION['uid'])) return ['user' => null];
        $u = $this->q('SELECT id_usuario,nombre,rol FROM usuarios WHERE id_usuario=?', [$_SESSION['uid']])->fetch();
        return ['user' => $u ? ['id' => $u['id_usuario'], 'nombre' => $u['nombre'], 'rol' => $u['rol']] : null];
    }
    public function a_register() {
        $n = trim($this->in['nombre'] ?? ''); $c = strtolower(trim($this->in['correo'] ?? '')); $p = $this->in['contrasena'] ?? '';
        if (!$n || !filter_var($c, FILTER_VALIDATE_EMAIL) || strlen($p) < 6) throw new Exception('Datos inválidos (contraseña mínimo 6 caracteres)');
        if ($this->q('SELECT 1 FROM usuarios WHERE correo=?', [$c])->fetch()) throw new Exception('El correo ya está registrado');
        $this->q('INSERT INTO usuarios(nombre,correo,contrasena) VALUES(?,?,?)', [$n, $c, password_hash($p, PASSWORD_DEFAULT)]);
        $id = (int)$this->db->lastInsertId();
        $this->q('INSERT INTO perfiles(usuario_id) VALUES(?)', [$id]);
        $this->q('INSERT INTO rachas(usuario_id) VALUES(?)', [$id]);
        return $this->loginAs(['id_usuario' => $id, 'nombre' => $n, 'rol' => 'usuario']);
    }
    public function a_login() {
        $u = $this->q('SELECT * FROM usuarios WHERE correo=?', [strtolower(trim($this->in['correo'] ?? ''))])->fetch();
        if (!$u || !password_verify($this->in['contrasena'] ?? '', $u['contrasena'])) throw new Exception('Correo o contraseña incorrectos');
        session_regenerate_id(true);
        return $this->loginAs($u);
    }
    public function a_logout() { session_destroy(); return ['ok' => true]; }

    /* ---------- Gamificación ---------- */
    private function racha(int $u): void {
        $r = $this->q('SELECT dias_consecutivos d, DATEDIFF(CURDATE(),DATE(ultima_conexion)) x FROM rachas WHERE usuario_id=?', [$u])->fetch();
        if (!$r) { $this->q('INSERT INTO rachas(usuario_id) VALUES(?)', [$u]); $r = ['d' => 0, 'x' => 0]; }
        $d = (int)$r['d'];
        if ($d == 0 || $r['x'] > 1) $d = 1; elseif ($r['x'] == 1) $d++; else return;
        $this->q('UPDATE rachas SET dias_consecutivos=?, mejor_racha=GREATEST(mejor_racha,?) WHERE usuario_id=?', [$d, $d, $u]);
    }
    private function badge(int $u, string $nombre): ?string {
        $i = $this->q('SELECT id_insignia FROM insignias WHERE nombre_insignia=?', [$nombre])->fetchColumn();
        if (!$i) return null;
        return $this->q('INSERT IGNORE INTO usuario_insignias(usuario_id,insignia_id) VALUES(?,?)', [$u, $i])->rowCount() ? $nombre : null;
    }
    public function a_stats() {
        $u = $this->uid();
        $r = $this->q('SELECT IF(DATEDIFF(CURDATE(),DATE(ultima_conexion))>1,0,dias_consecutivos) dias, mejor_racha mejor,
                       (DATEDIFF(CURDATE(),DATE(ultima_conexion))=0 AND dias_consecutivos>0) hoy FROM rachas WHERE usuario_id=?', [$u])->fetch() ?: ['dias'=>0,'mejor'=>0,'hoy'=>0];
        $r['hoy'] = (bool)$r['hoy'];
        $r['xp'] = (int)$this->q('SELECT COALESCE(SUM(cantidad),0) FROM puntos_experiencia WHERE usuario_id=?', [$u])->fetchColumn();
        $r['palabras'] = (int)$this->q("SELECT COUNT(DISTINCT lv.vocabulario_id) FROM leccion_vocabulario lv JOIN progreso_usuario p ON p.leccion_id=lv.leccion_id AND p.usuario_id=? AND p.estado='completada'", [$u])->fetchColumn();
        $r['total_palabras'] = (int)$this->q('SELECT COUNT(*) FROM vocabulario')->fetchColumn();
        $r['insignias'] = $this->q('SELECT i.nombre_insignia,i.descripcion,ui.fecha_obtencion FROM insignias i JOIN usuario_insignias ui ON ui.insignia_id=i.id_insignia WHERE ui.usuario_id=?', [$u])->fetchAll();
        return $r;
    }

    /* ---------- Contenido para el usuario ---------- */
    public function a_curso() {
        $u = $this->uid();
        $rows = $this->q("SELECT n.id_nivel,n.nombre_nivel,un.id_unidad,un.titulo_unidad,l.id_leccion,l.titulo,
                COALESCE(p.estado,'pendiente') estado, COALESCE(p.porcentaje,0) porcentaje
            FROM niveles n LEFT JOIN unidades un ON un.nivel_id=n.id_nivel LEFT JOIN lecciones l ON l.unidad_id=un.id_unidad
            LEFT JOIN progreso_usuario p ON p.leccion_id=l.id_leccion AND p.usuario_id=?
            ORDER BY n.orden,un.numero_orden,l.orden", [$u])->fetchAll();
        $N = [];
        foreach ($rows as $r) {
            $N[$r['id_nivel']]['id_nivel'] = $r['id_nivel']; $N[$r['id_nivel']]['nombre_nivel'] = $r['nombre_nivel'];
            if (!$r['id_unidad']) continue;
            $N[$r['id_nivel']]['unidades'][$r['id_unidad']]['id_unidad'] = $r['id_unidad'];
            $N[$r['id_nivel']]['unidades'][$r['id_unidad']]['titulo_unidad'] = $r['titulo_unidad'];
            if ($r['id_leccion']) $N[$r['id_nivel']]['unidades'][$r['id_unidad']]['lecciones'][] =
                ['id_leccion' => $r['id_leccion'], 'titulo' => $r['titulo'], 'estado' => $r['estado'], 'porcentaje' => (float)$r['porcentaje']];
        }
        return array_values(array_map(function ($n) {
            $n['unidades'] = array_values(array_map(function ($x) {
                $x['lecciones'] = $x['lecciones'] ?? [];
                $x['total'] = count($x['lecciones']);
                $x['hechas'] = count(array_filter($x['lecciones'], fn($l) => $l['estado'] == 'completada'));
                return $x;
            }, $n['unidades'] ?? []));
            return $n;
        }, $N));
    }
    public function a_leccion() {
        $this->uid(); $id = (int)($_GET['id'] ?? 0);
        $l = $this->q('SELECT * FROM lecciones WHERE id_leccion=?', [$id])->fetch();
        if (!$l) throw new Exception('Lección no encontrada');
        $l['vocabulario'] = $this->q('SELECT v.* FROM vocabulario v JOIN leccion_vocabulario lv ON lv.vocabulario_id=v.id_vocabulario WHERE lv.leccion_id=?', [$id])->fetchAll();
        return $l;
    }
    public function a_quiz() {
        $this->uid(); $id = (int)($_GET['id'] ?? 0);
        $words = $this->q('SELECT v.* FROM vocabulario v JOIN leccion_vocabulario lv ON lv.vocabulario_id=v.id_vocabulario WHERE lv.leccion_id=?', [$id])->fetchAll();
        if (!$words) throw new Exception('Esta lección aún no tiene vocabulario');
        $all = array_unique(array_column($this->q('SELECT traduccion_espanol FROM vocabulario')->fetchAll(), 'traduccion_espanol'));
        shuffle($words); $out = [];
        foreach ($words as $w) {
            $otros = array_values(array_diff($all, [$w['traduccion_espanol']])); shuffle($otros);
            $op = array_merge(array_slice($otros, 0, 3), [$w['traduccion_espanol']]); shuffle($op);
            $out[] = ['pregunta' => $w['termino_nahuatl'], 'imagen' => $w['imgreferencia'], 'opciones' => $op, 'correcta' => $w['traduccion_espanol']];
        }
        return $out;
    }
    public function a_completar() {
        $u = $this->uid(); $id = (int)($this->in['id'] ?? 0);
        $a = (int)($this->in['aciertos'] ?? 0); $t = max(1, (int)($this->in['total'] ?? 1)); $a = min($a, $t);
        $pct = round($a / $t * 100, 2);
        $prev = $this->q('SELECT estado,porcentaje FROM progreso_usuario WHERE usuario_id=? AND leccion_id=?', [$u, $id])->fetch();
        $ya = $prev && $prev['estado'] == 'completada';
        $estado = ($pct >= 60 || $ya) ? 'completada' : 'en_progreso';
        $pct = max($pct, (float)($prev['porcentaje'] ?? 0));
        $this->q('INSERT INTO progreso_usuario(usuario_id,leccion_id,estado,porcentaje) VALUES(?,?,?,?)
                  ON DUPLICATE KEY UPDATE estado=VALUES(estado), porcentaje=VALUES(porcentaje)', [$u, $id, $estado, $pct]);
        $xp = $a * 10 + (!$ya && $estado == 'completada' ? 20 : 0);
        $this->q('INSERT INTO puntos_experiencia(usuario_id,cantidad,motivo) VALUES(?,?,?)', [$u, $xp, "Práctica de lección $id"]);
        $this->racha($u);
        $s = $this->a_stats(); $nuevas = [];
        $hechas = (int)$this->q("SELECT COUNT(*) FROM progreso_usuario WHERE usuario_id=? AND estado='completada'", [$u])->fetchColumn();
        if ($hechas >= 1) $nuevas[] = $this->badge($u, 'Primer paso');
        if ($s['dias'] >= 3) $nuevas[] = $this->badge($u, 'Constante');
        if ($s['palabras'] >= 10) $nuevas[] = $this->badge($u, 'Tlajtolli');
        return ['xp' => $xp, 'aprobado' => $estado == 'completada', 'insignias' => array_values(array_filter($nuevas))];
    }
    public function a_vocab() {
        $u = $this->uid();
        return $this->q("SELECT v.*, MIN(un.titulo_unidad) lista, COALESCE(MAX(p.estado='completada'),0) aprendida
            FROM vocabulario v LEFT JOIN leccion_vocabulario lv ON lv.vocabulario_id=v.id_vocabulario
            LEFT JOIN lecciones l ON l.id_leccion=lv.leccion_id LEFT JOIN unidades un ON un.id_unidad=l.unidad_id
            LEFT JOIN progreso_usuario p ON p.leccion_id=l.id_leccion AND p.usuario_id=?
            GROUP BY v.id_vocabulario ORDER BY lista, v.termino_nahuatl", [$u])->fetchAll();
    }
    public function a_palabra_dia() {
        $n = (int)$this->q('SELECT COUNT(*) FROM vocabulario')->fetchColumn();
        if (!$n) return null;
        $off = (int)date('z') % $n;
        return $this->q("SELECT * FROM vocabulario ORDER BY id_vocabulario LIMIT 1 OFFSET $off")->fetch();
    }
    public function a_buscar() {
        $k = '%' . ($_GET['q'] ?? '') . '%';
        return $this->q('SELECT * FROM vocabulario WHERE termino_nahuatl LIKE ? OR traduccion_espanol LIKE ? LIMIT 20', [$k, $k])->fetchAll();
    }

    /* ---------- Administrador (CRUD genérico) ---------- */
    private function tabla(): array {
        $t = $_GET['t'] ?? '';
        if (!isset(self::T[$t])) throw new Exception('Tabla inválida');
        return [$t, self::T[$t][0], self::T[$t][1]];
    }
    public function a_admin_list() { [$t, $pk] = $this->tabla(); return $this->q("SELECT * FROM $t ORDER BY $pk DESC")->fetchAll(); }
    public function a_admin_save() {
        [$t, $pk, $cols] = $this->tabla(); $d = $this->in['data'] ?? [];
        $v = array_map(fn($c) => (($d[$c] ?? '') === '') ? null : $d[$c], $cols);
        if (!empty($d[$pk])) {
            $this->q("UPDATE $t SET " . implode(',', array_map(fn($c) => "$c=?", $cols)) . " WHERE $pk=?", [...$v, $d[$pk]]);
        } else {
            $this->q("INSERT INTO $t(" . implode(',', $cols) . ') VALUES(' . implode(',', array_fill(0, count($cols), '?')) . ')', $v);
        }
        return ['ok' => true];
    }
    public function a_admin_delete() { [$t, $pk] = $this->tabla(); $this->q("DELETE FROM $t WHERE $pk=?", [$this->in['id'] ?? 0]); return ['ok' => true]; }
    public function a_admin_upload() {
        $f = $_FILES['img'] ?? null;
        $ext = strtolower(pathinfo($f['name'] ?? '', PATHINFO_EXTENSION));
        if (!$f || $f['error'] || !in_array($ext, ['jpg','jpeg','png','webp','gif']) || $f['size'] > 3000000) throw new Exception('Imagen inválida (jpg, png, webp, gif; máx 3 MB)');
        $name = uniqid('img_') . ".$ext";
        move_uploaded_file($f['tmp_name'], __DIR__ . "/../uploads/$name");
        return ['ruta' => "uploads/$name"];
    }
}
(new Api())->run();
