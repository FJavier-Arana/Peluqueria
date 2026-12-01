-- Ejecutar una vez en la base de datos peluqueria existente.
CREATE TABLE IF NOT EXISTS `disponibilidad_peluquero` (
  `id_peluquero` int(11) NOT NULL,
  `dia_semana` tinyint(1) NOT NULL,
  `manana_inicio` time DEFAULT NULL,
  `manana_fin` time DEFAULT NULL,
  `tarde_inicio` time DEFAULT NULL,
  `tarde_fin` time DEFAULT NULL,
  PRIMARY KEY (`id_peluquero`, `dia_semana`),
  CONSTRAINT `disponibilidad_peluquero_ibfk_1` FOREIGN KEY (`id_peluquero`) REFERENCES `peluquero` (`id_peluquero`) ON DELETE CASCADE,
  CONSTRAINT `chk_disponibilidad_dia` CHECK (`dia_semana` BETWEEN 1 AND 7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `cierre_peluquero` (
  `id_peluquero` int(11) NOT NULL,
  `fecha` date NOT NULL,
  PRIMARY KEY (`id_peluquero`, `fecha`),
  CONSTRAINT `cierre_peluquero_ibfk_1` FOREIGN KEY (`id_peluquero`) REFERENCES `peluquero` (`id_peluquero`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
