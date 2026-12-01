-- Ejecutar una vez si ya se había instalado migracion_disponibilidad.sql.
-- Conserva los horarios existentes y los reparte entre mañana y tarde.
ALTER TABLE `disponibilidad_peluquero`
  ADD COLUMN `manana_inicio` time DEFAULT NULL,
  ADD COLUMN `manana_fin` time DEFAULT NULL,
  ADD COLUMN `tarde_inicio` time DEFAULT NULL,
  ADD COLUMN `tarde_fin` time DEFAULT NULL;

UPDATE `disponibilidad_peluquero`
SET
  `manana_inicio` = CASE WHEN `hora_inicio` < '12:00:00' THEN `hora_inicio` ELSE NULL END,
  `manana_fin` = CASE WHEN `hora_inicio` < '12:00:00' THEN LEAST(`hora_fin`, '12:00:00') ELSE NULL END,
  `tarde_inicio` = CASE WHEN `hora_fin` > '12:00:00' THEN GREATEST(`hora_inicio`, '12:00:00') ELSE NULL END,
  `tarde_fin` = CASE WHEN `hora_fin` > '12:00:00' THEN `hora_fin` ELSE NULL END;

ALTER TABLE `disponibilidad_peluquero`
  DROP CONSTRAINT `chk_disponibilidad_horas`,
  MODIFY COLUMN `hora_inicio` time DEFAULT NULL,
  MODIFY COLUMN `hora_fin` time DEFAULT NULL;
