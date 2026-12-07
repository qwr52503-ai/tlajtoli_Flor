CREATE DATABASE IF NOT EXISTS TLAJTOLI CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE TLAJTOLI;

CREATE TABLE usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    correo VARCHAR(150) NOT NULL UNIQUE,
    contrasena VARCHAR(255) NOT NULL,
    rol ENUM('usuario','admin') NOT NULL DEFAULT 'usuario',
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE perfiles (
    id_perfil INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    foto_perfil VARCHAR(255),
    biografia TEXT,
    CONSTRAINT fk_perfiles_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id_usuario) ON DELETE CASCADE
);
CREATE TABLE niveles (
    id_nivel INT AUTO_INCREMENT PRIMARY KEY,
    nombre_nivel VARCHAR(100) NOT NULL,
    orden INT NOT NULL,
    descripcion TEXT
);
CREATE TABLE unidades (
    id_unidad INT AUTO_INCREMENT PRIMARY KEY,
    nivel_id INT NOT NULL,
    titulo_unidad VARCHAR(150) NOT NULL,
    numero_orden INT NOT NULL,
    CONSTRAINT fk_unidades_nivel FOREIGN KEY (nivel_id) REFERENCES niveles(id_nivel) ON DELETE CASCADE
);
CREATE TABLE lecciones (
    id_leccion INT AUTO_INCREMENT PRIMARY KEY,
    unidad_id INT NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    contenido_teorico TEXT,
    orden INT NOT NULL,
    CONSTRAINT fk_lecciones_unidad FOREIGN KEY (unidad_id) REFERENCES unidades(id_unidad) ON DELETE CASCADE
);
CREATE TABLE vocabulario (
    id_vocabulario INT AUTO_INCREMENT PRIMARY KEY,
    termino_nahuatl VARCHAR(100) NOT NULL,
    traduccion_espanol VARCHAR(100) NOT NULL,
    categoria_gramatical VARCHAR(50),
    imgreferencia VARCHAR(255)
);
CREATE TABLE leccion_vocabulario (
    id_leccion_vocabulario INT AUTO_INCREMENT PRIMARY KEY,
    leccion_id INT NOT NULL,
    vocabulario_id INT NOT NULL,
    CONSTRAINT fk_leccionvocab_leccion FOREIGN KEY (leccion_id) REFERENCES lecciones(id_leccion) ON DELETE CASCADE,
    CONSTRAINT fk_leccionvocab_vocabulario FOREIGN KEY (vocabulario_id) REFERENCES vocabulario(id_vocabulario) ON DELETE CASCADE
);
CREATE TABLE evaluaciones (
    id_evaluacion INT AUTO_INCREMENT PRIMARY KEY,
    leccion_id INT NOT NULL,
    titulo_evaluacion VARCHAR(150) NOT NULL,
    puntaje_maximo INT NOT NULL,
    CONSTRAINT fk_evaluaciones_leccion FOREIGN KEY (leccion_id) REFERENCES lecciones(id_leccion) ON DELETE CASCADE
);
CREATE TABLE preguntas (
    id_pregunta INT AUTO_INCREMENT PRIMARY KEY,
    evaluacion_id INT NOT NULL,
    enunciado TEXT NOT NULL,
    tipo_pregunta VARCHAR(50) NOT NULL,
    CONSTRAINT fk_preguntas_evaluacion FOREIGN KEY (evaluacion_id) REFERENCES evaluaciones(id_evaluacion) ON DELETE CASCADE
);
CREATE TABLE respuestas_usuario (
    id_respuesta_usr INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    pregunta_id INT NOT NULL,
    respuesta_dada TEXT NOT NULL,
    es_correcta BOOLEAN NOT NULL,
    CONSTRAINT fk_respuestas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id_usuario) ON DELETE CASCADE,
    CONSTRAINT fk_respuestas_pregunta FOREIGN KEY (pregunta_id) REFERENCES preguntas(id_pregunta) ON DELETE CASCADE
);
CREATE TABLE progreso_usuario (
    id_progreso INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    leccion_id INT NOT NULL,
    estado VARCHAR(50) NOT NULL,
    porcentaje DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    CONSTRAINT fk_progreso_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id_usuario) ON DELETE CASCADE,
    CONSTRAINT fk_progreso_leccion FOREIGN KEY (leccion_id) REFERENCES lecciones(id_leccion) ON DELETE CASCADE
);
CREATE TABLE puntos_experiencia (
    id_punto INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    cantidad INT NOT NULL,
    motivo VARCHAR(150),
    fecha_obtencion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_puntos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id_usuario) ON DELETE CASCADE
);
CREATE TABLE insignias (
    id_insignia INT AUTO_INCREMENT PRIMARY KEY,
    nombre_insignia VARCHAR(100) NOT NULL,
    descripcion TEXT,
    icono_url VARCHAR(255)
);
CREATE TABLE usuario_insignias (
    id_usr_insignia INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    insignia_id INT NOT NULL,
    fecha_obtencion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_usrinsignias_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id_usuario) ON DELETE CASCADE,
    CONSTRAINT fk_usrinsignias_insignia FOREIGN KEY (insignia_id) REFERENCES insignias(id_insignia) ON DELETE CASCADE
);
CREATE TABLE rachas (
    id_racha INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    dias_consecutivos INT NOT NULL DEFAULT 0,
    mejor_racha INT NOT NULL DEFAULT 0,
    ultima_conexion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_rachas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id_usuario) ON DELETE CASCADE
);
CREATE TABLE notificaciones (
    id_notificacion INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    mensaje TEXT NOT NULL,
    leida BOOLEAN NOT NULL DEFAULT FALSE,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notificaciones_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id_usuario) ON DELETE CASCADE
);


-- ===== Ajustes e índices únicos =====
ALTER TABLE progreso_usuario ADD UNIQUE (usuario_id, leccion_id);
ALTER TABLE rachas ADD UNIQUE (usuario_id);
ALTER TABLE usuario_insignias ADD UNIQUE (usuario_id, insignia_id);
ALTER TABLE leccion_vocabulario ADD UNIQUE (leccion_id, vocabulario_id);

-- ===== Datos de ejemplo (edítalos desde el panel admin; verifica la variante de náhuatl de tu región) =====
INSERT INTO niveles (nombre_nivel, orden, descripcion) VALUES ('Nivel 1',1,'Primeros pasos'),('Nivel 2',2,'Vida cotidiana');
INSERT INTO unidades (nivel_id, titulo_unidad, numero_orden) VALUES (1,'Saluda a la gente',1),(1,'La naturaleza',2);
INSERT INTO lecciones (unidad_id, titulo, contenido_teorico, orden) VALUES
 (1,'Saludos básicos','En náhuatl los saludos expresan respeto. "Niltze" es un saludo común y "tlazohcamati" se usa para agradecer.',1),
 (1,'Sí y no','Para afirmar se usa "quema" y para negar "ahmo".',2),
 (2,'Elementos de la naturaleza','Muchas palabras náhuatl terminan en -tl, -tli o -li (absolutivo): atl, tepetl, xochitl, tlalli.',1);
INSERT INTO vocabulario (termino_nahuatl, traduccion_espanol, categoria_gramatical) VALUES
 ('niltze','hola','saludo'),('tlazohcamati','gracias','expresión'),('cualli tonalli','buenos días','saludo'),
 ('quema','sí','adverbio'),('ahmo','no','adverbio'),('cualli','bueno','adjetivo'),
 ('atl','agua','sustantivo'),('tonatiuh','sol','sustantivo'),('metztli','luna','sustantivo'),
 ('tepetl','cerro','sustantivo'),('xochitl','flor','sustantivo'),('tlalli','tierra','sustantivo');
INSERT INTO leccion_vocabulario (leccion_id, vocabulario_id) VALUES (1,1),(1,2),(1,3),(2,4),(2,5),(2,6),(3,7),(3,8),(3,9),(3,10),(3,11),(3,12);
INSERT INTO insignias (nombre_insignia, descripcion) VALUES
 ('Primer paso','Completaste tu primera lección'),('Constante','3 días seguidos de práctica'),('Tlajtolli','Aprendiste 10 palabras');
