-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: localhost
-- Tiempo de generación: 01-12-2026 a las 13:45:55
-- Versión del servidor: 10.4.32-MariaDB
-- Versión de PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `peluqueria`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `cita`
--

CREATE TABLE `cita` (
  `id_cita` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `id_peluquero` int(11) NOT NULL,
  `id_pelado` int(11) NOT NULL,
  `fecha_cita` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `cita`
--

INSERT INTO `cita` (`id_cita`, `id_user`, `id_peluquero`, `id_pelado`, `fecha_cita`) VALUES
(8, 7, 5, 2, '2026-12-19 18:30:00');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `pelado`
--

CREATE TABLE `pelado` (
  `id_pelado` int(11) NOT NULL,
  `nombre_pelado` varchar(100) NOT NULL,
  `precio_pelado` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `pelado`
--

INSERT INTO `pelado` (`id_pelado`, `nombre_pelado`, `precio_pelado`) VALUES
(1, 'Pelo', 12.00),
(2, 'Barba', 8.00),
(3, 'Tinte', 30.00);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `peluquero`
--

CREATE TABLE `peluquero` (
  `id_peluquero` int(11) NOT NULL,
  `nombre_peluquero` varchar(100) NOT NULL,
  `id_user` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `peluquero`
--

INSERT INTO `peluquero` (`id_peluquero`, `nombre_peluquero`, `id_user`) VALUES
(3, 'peluquero1', 4),
(5, 'peluquero2', 5);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `peluquero_pelado`
--

-- Disponibilidad semanal en dos turnos independientes por peluquero.
CREATE TABLE `disponibilidad_peluquero` (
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

-- Cierres puntuales para vacaciones, asuntos personales, etc.
CREATE TABLE `cierre_peluquero` (
  `id_peluquero` int(11) NOT NULL,
  `fecha` date NOT NULL,
  PRIMARY KEY (`id_peluquero`, `fecha`),
  CONSTRAINT `cierre_peluquero_ibfk_1` FOREIGN KEY (`id_peluquero`) REFERENCES `peluquero` (`id_peluquero`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


CREATE TABLE `peluquero_pelado` (
  `id_peluquero` int(11) NOT NULL,
  `id_pelado` int(11) NOT NULL,
  `precio` decimal(6,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `peluquero_pelado`
--

INSERT INTO `peluquero_pelado` (`id_peluquero`, `id_pelado`, `precio`) VALUES
(3, 1, 35.00),
(3, 2, 20.00),
(5, 1, 5.00),
(5, 2, 10.00),
(5, 3, 20.00);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `usuario`
--

CREATE TABLE `usuario` (
  `id_user` int(11) NOT NULL,
  `nombre_user` varchar(100) NOT NULL,
  `contraseña_user` varchar(255) NOT NULL,
  `numero_user` varchar(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `usuario`
--

INSERT INTO `usuario` (`id_user`, `nombre_user`, `contraseña_user`, `numero_user`) VALUES
(4, 'peluquero1', '$2y$10$5n43j8GQahAzhcUpk9PK6evHQEg7brmUxDbmhGo4SH50j4rGgV5Di', '123123'),
(5, 'peluquero2', '$2y$10$Wa0nNbr6v3sedOgh41BKcuB4M/vF9VdmsUUJeTE70U4iUEBQZfatO', '3456789'),
(7, 'paco', '$2y$10$aHKxDbIWlOoFPWpWfe0PR.C4mYuVd4kZFxNNt1AJlO5ThQLj6wwaa', '13123123');

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `cita`
--
ALTER TABLE `cita`
  ADD PRIMARY KEY (`id_cita`),
  ADD UNIQUE KEY `id_peluquero` (`id_peluquero`,`fecha_cita`),
  ADD KEY `id_user` (`id_user`),
  ADD KEY `id_pelado` (`id_pelado`);

--
-- Indices de la tabla `pelado`
--
ALTER TABLE `pelado`
  ADD PRIMARY KEY (`id_pelado`);

--
-- Indices de la tabla `peluquero`
--
ALTER TABLE `peluquero`
  ADD PRIMARY KEY (`id_peluquero`),
  ADD UNIQUE KEY `id_user` (`id_user`);

--
-- Indices de la tabla `peluquero_pelado`
--
ALTER TABLE `peluquero_pelado`
  ADD PRIMARY KEY (`id_peluquero`,`id_pelado`),
  ADD KEY `id_pelado` (`id_pelado`);

--
-- Indices de la tabla `usuario`
--
ALTER TABLE `usuario`
  ADD PRIMARY KEY (`id_user`),
  ADD UNIQUE KEY `nombre_user` (`nombre_user`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `cita`
--
ALTER TABLE `cita`
  MODIFY `id_cita` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT de la tabla `pelado`
--
ALTER TABLE `pelado`
  MODIFY `id_pelado` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `peluquero`
--
ALTER TABLE `peluquero`
  MODIFY `id_peluquero` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT de la tabla `usuario`
--
ALTER TABLE `usuario`
  MODIFY `id_user` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `cita`
--
ALTER TABLE `cita`
  ADD CONSTRAINT `cita_ibfk_1` FOREIGN KEY (`id_user`) REFERENCES `usuario` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `cita_ibfk_2` FOREIGN KEY (`id_peluquero`) REFERENCES `peluquero` (`id_peluquero`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `cita_ibfk_3` FOREIGN KEY (`id_pelado`) REFERENCES `pelado` (`id_pelado`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Filtros para la tabla `peluquero_pelado`
--
ALTER TABLE `peluquero_pelado`
  ADD CONSTRAINT `peluquero_pelado_ibfk_1` FOREIGN KEY (`id_peluquero`) REFERENCES `peluquero` (`id_peluquero`) ON DELETE CASCADE,
  ADD CONSTRAINT `peluquero_pelado_ibfk_2` FOREIGN KEY (`id_pelado`) REFERENCES `pelado` (`id_pelado`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
