-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1
-- Tiempo de generación: 16-12-2026 a las 20:37:35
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
-- Base de datos: `queremos_ocumare`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `appointments`
--

CREATE TABLE `appointments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `patient_id` bigint(20) UNSIGNED NOT NULL,
  `doctor_id` bigint(20) UNSIGNED DEFAULT NULL,
  `date` date NOT NULL,
  `time` time NOT NULL,
  `status` varchar(255) NOT NULL DEFAULT 'pending',
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_status` enum('unpaid','paid') NOT NULL DEFAULT 'unpaid',
  `payment_method` varchar(255) DEFAULT NULL,
  `specialty` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `appointments`
--

INSERT INTO `appointments` (`id`, `patient_id`, `doctor_id`, `date`, `time`, `status`, `price`, `payment_status`, `payment_method`, `specialty`, `notes`, `created_at`, `updated_at`) VALUES
(7, 3, 19, '2026-09-30', '12:08:00', 'pending', 15.00, 'unpaid', NULL, 'Consulta', NULL, '2026-09-30 20:08:22', '2026-09-30 20:08:22'),
(19, 3, 19, '2026-11-26', '15:06:00', 'attended', 15.00, 'unpaid', NULL, 'Consulta', 'siente malestar general', '2026-11-26 23:06:26', '2026-11-26 23:25:08');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `cache`
--

CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `cache_locks`
--

CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `cash_movements`
--

CREATE TABLE `cash_movements` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `type` enum('in','out') NOT NULL,
  `category` varchar(255) NOT NULL,
  `payment_method` varchar(255) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `appointment_id` bigint(20) UNSIGNED DEFAULT NULL,
  `doctor_id` bigint(20) UNSIGNED DEFAULT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `date` date NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `cash_movements`
--

INSERT INTO `cash_movements` (`id`, `amount`, `type`, `category`, `payment_method`, `description`, `appointment_id`, `doctor_id`, `user_id`, `date`, `created_at`, `updated_at`) VALUES
(1, 5.00, 'out', 'supply_purchase', 'Efectivo', 'Compra de insumos OE-000001 · Proveedor: libreria querido niño · Factura 7654', NULL, NULL, 1, '2026-12-16', '2026-12-16 22:07:36', '2026-12-16 22:07:36');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `consulting_rooms`
--

CREATE TABLE `consulting_rooms` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(255) NOT NULL,
  `location` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `opens_at` varchar(5) NOT NULL DEFAULT '07:00',
  `closes_at` varchar(5) NOT NULL DEFAULT '19:00',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `consulting_rooms`
--

INSERT INTO `consulting_rooms` (`id`, `name`, `location`, `notes`, `opens_at`, `closes_at`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'Consultorio 1 Rosa Teran', 'planta baja ala izquierda', 'equipo para ECO', '07:00', '19:00', 1, '2026-12-15 17:43:52', '2026-12-15 17:43:52'),
(2, 'Consultorio 2 Miguel Torres', 'Planta Baja ala izquierda segundo', NULL, '07:00', '19:00', 1, '2026-12-15 17:44:23', '2026-12-15 17:44:23'),
(3, 'Consultorio 3', 'Planta baja final izquierda', 'Equipo Cardiologia', '07:00', '19:00', 1, '2026-12-15 18:08:28', '2026-12-15 18:08:28'),
(4, 'Consultorio 4', 'Planta Baja final derecha', NULL, '07:00', '19:00', 1, '2026-12-15 18:08:53', '2026-12-15 18:08:53');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `consulting_room_assignments`
--

CREATE TABLE `consulting_room_assignments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `consulting_room_id` bigint(20) UNSIGNED NOT NULL,
  `doctor_id` bigint(20) UNSIGNED NOT NULL,
  `day` varchar(10) NOT NULL,
  `start_time` varchar(5) NOT NULL,
  `end_time` varchar(5) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `consulting_room_assignments`
--

INSERT INTO `consulting_room_assignments` (`id`, `consulting_room_id`, `doctor_id`, `day`, `start_time`, `end_time`, `created_at`, `updated_at`) VALUES
(2, 2, 19, 'wednesday', '13:00', '16:00', '2026-12-15 17:44:50', '2026-12-15 17:44:50'),
(5, 1, 43, 'wednesday', '08:00', '16:00', '2026-12-15 18:02:21', '2026-12-15 18:02:21'),
(9, 3, 19, 'thursday', '13:00', '18:00', '2026-12-15 18:10:40', '2026-12-15 18:10:40'),
(10, 4, 42, 'friday', '08:00', '13:00', '2026-12-15 18:13:06', '2026-12-15 18:13:06'),
(12, 1, 43, 'friday', '08:00', '16:00', '2026-12-15 18:13:31', '2026-12-15 18:13:31'),
(13, 2, 19, 'monday', '08:00', '12:00', '2026-12-15 18:14:34', '2026-12-15 18:14:34'),
(14, 1, 43, 'monday', '08:00', '16:00', '2026-12-15 18:14:40', '2026-12-15 18:14:40');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `doctor_profiles`
--

CREATE TABLE `doctor_profiles` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `bio` text DEFAULT NULL,
  `professional_id` varchar(255) DEFAULT NULL,
  `secondary_phone` varchar(30) DEFAULT NULL,
  `working_days` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`working_days`)),
  `working_hours` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`working_hours`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `doctor_profiles`
--

INSERT INTO `doctor_profiles` (`id`, `user_id`, `bio`, `professional_id`, `secondary_phone`, `working_days`, `working_hours`, `created_at`, `updated_at`) VALUES
(4, 3, NULL, NULL, NULL, NULL, NULL, '2026-02-20 20:42:58', '2026-02-20 20:42:58'),
(5, 1, NULL, NULL, NULL, NULL, NULL, '2026-08-12 23:17:00', '2026-08-12 23:17:00'),
(6, 19, NULL, NULL, NULL, '[\"monday\",\"wednesday\",\"thursday\"]', '{\"monday\":{\"start\":\"08:00\",\"end\":\"12:00\"},\"wednesday\":{\"start\":\"13:00\",\"end\":\"16:00\"},\"thursday\":{\"start\":\"13:00\",\"end\":\"18:00\"}}', '2026-09-30 20:07:00', '2026-12-15 17:35:04'),
(7, 42, NULL, NULL, NULL, '[\"friday\"]', '{\"friday\":{\"start\":\"08:00\",\"end\":\"13:00\"}}', '2026-12-15 17:47:03', '2026-12-15 17:47:30'),
(8, 43, NULL, NULL, NULL, '[\"monday\",\"wednesday\",\"friday\"]', '{\"monday\":{\"start\":\"08:00\",\"end\":\"16:00\"},\"wednesday\":{\"start\":\"08:00\",\"end\":\"16:00\"},\"friday\":{\"start\":\"08:00\",\"end\":\"16:00\"}}', '2026-12-15 18:01:14', '2026-12-15 18:01:45');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `doctor_specialty`
--

CREATE TABLE `doctor_specialty` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `medical_specialty_id` bigint(20) UNSIGNED NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `doctor_specialty`
--

INSERT INTO `doctor_specialty` (`id`, `user_id`, `medical_specialty_id`, `created_at`, `updated_at`) VALUES
(7, 19, 1, NULL, NULL),
(10, 43, 5, NULL, NULL);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `especialidad_estudios`
--

CREATE TABLE `especialidad_estudios` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `especialidad_id` bigint(20) UNSIGNED NOT NULL,
  `estudio` varchar(255) NOT NULL,
  `costo` decimal(10,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `especialidad_estudios`
--

INSERT INTO `especialidad_estudios` (`id`, `especialidad_id`, `estudio`, `costo`, `created_at`, `updated_at`) VALUES
(1, 1, 'Electrocardiograma', 30.00, '2026-02-05 04:47:02', '2026-02-05 04:47:02'),
(2, 2, 'Elecctrocardiograma', 20.00, '2026-02-05 04:47:51', '2026-02-05 04:47:51'),
(3, 2, 'Evaluación Cardiovascular', 20.00, '2026-02-05 04:48:11', '2026-02-05 04:48:11'),
(4, 4, 'Infiltracion', 30.00, '2026-02-05 04:48:40', '2026-02-05 04:48:40'),
(5, 4, 'yeso', 10.00, '2026-02-05 04:48:51', '2026-02-05 04:48:51'),
(6, 5, 'Ecografia', 20.00, '2026-02-05 04:49:10', '2026-02-05 04:49:10'),
(7, 5, 'Citología', 15.00, '2026-02-05 04:49:22', '2026-02-05 04:49:22');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `failed_jobs`
--

CREATE TABLE `failed_jobs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `jobs`
--

CREATE TABLE `jobs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint(3) UNSIGNED NOT NULL,
  `reserved_at` int(10) UNSIGNED DEFAULT NULL,
  `available_at` int(10) UNSIGNED NOT NULL,
  `created_at` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `job_batches`
--

CREATE TABLE `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int(11) NOT NULL,
  `pending_jobs` int(11) NOT NULL,
  `failed_jobs` int(11) NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext DEFAULT NULL,
  `cancelled_at` int(11) DEFAULT NULL,
  `created_at` int(11) NOT NULL,
  `finished_at` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `medical_histories`
--

CREATE TABLE `medical_histories` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `patient_id` bigint(20) UNSIGNED NOT NULL,
  `doctor_id` bigint(20) UNSIGNED NOT NULL,
  `diagnosis` text NOT NULL,
  `treatment` text NOT NULL,
  `prescriptions` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`prescriptions`)),
  `attachments_path` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`attachments_path`)),
  `notes` text DEFAULT NULL,
  `certificate_type` varchar(255) DEFAULT NULL,
  `rest_from` date DEFAULT NULL,
  `rest_to` date DEFAULT NULL,
  `certificate_notes` text DEFAULT NULL,
  `date` date NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `medical_histories`
--

INSERT INTO `medical_histories` (`id`, `patient_id`, `doctor_id`, `diagnosis`, `treatment`, `prescriptions`, `attachments_path`, `notes`, `certificate_type`, `rest_from`, `rest_to`, `certificate_notes`, `date`, `created_at`, `updated_at`) VALUES
(5, 3, 1, 'paciente con malesta general', 'atamel cada 8 horas por 3 dias', NULL, NULL, NULL, 'attendance', NULL, NULL, NULL, '2026-11-26', '2026-11-26 23:25:08', '2026-11-26 23:33:25');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `medical_history_attachments`
--

CREATE TABLE `medical_history_attachments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `medical_history_id` bigint(20) UNSIGNED NOT NULL,
  `type` varchar(255) NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `path` varchar(255) NOT NULL,
  `disk` varchar(255) NOT NULL,
  `mime_type` varchar(255) DEFAULT NULL,
  `size` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `uploaded_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `medical_specialties`
--

CREATE TABLE `medical_specialties` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `medical_specialties`
--

INSERT INTO `medical_specialties` (`id`, `name`, `description`, `created_at`, `updated_at`) VALUES
(1, 'Cardiología', 'médico especialista en el diagnóstico, tratamiento y prevención de las enfermedades del corazón y del aparato circulatorio (vasos sanguíneos). Se encarga de afecciones como hipertensión, arritmias, infartos e insuficiencia cardíaca, utilizando pruebas funcionales, fármacos y procedimientos intervencionistas. ', '2026-02-01 06:45:53', '2026-02-01 06:45:53'),
(2, 'Internista', 'especialista en medicina de adultos enfocado en la atención integral, diagnóstico y tratamiento no quirúrgico de enfermedades complejas, crónicas y sistémicas. Actúa como médico de cabecera, gestionando la salud general del paciente (corazón, pulmones, riñones, etc.) y coordinando cuidados entre otros especialistas. ', '2026-02-01 06:46:38', '2026-02-01 06:46:38'),
(3, 'Fisiatra', 'experto encargado de diagnosticar, tratar y prevenir discapacidades o lesiones funcionales sin cirugía. Su objetivo es restaurar la movilidad, independencia y calidad de vida en pacientes con dolores crónicos, lesiones medulares, secuelas de ACV o problemas musculoesqueléticos. ', '2026-02-01 06:47:14', '2026-02-01 06:47:14'),
(4, 'Traumatología', 'especialista encargado de estudiar, diagnosticar, prevenir y tratar —quirúrgica o conservadoramente— las lesiones y enfermedades del aparato locomotor, que incluyen huesos, articulaciones, músculos, tendones y ligamentos. Abordan fracturas, lesiones deportivas y dolores crónicos, trabajando para recuperar la movilidad y función corporal. ', '2026-02-01 06:48:05', '2026-02-01 06:48:05'),
(5, 'Gineco-ostetricia', 'especialista encargado de la salud integral de la mujer, combinando la atención del sistema reproductivo (ginecología) con el cuidado del embarazo, parto y posparto (obstetricia). Diagnostican y tratan enfermedades ginecológicas, realizan cirugías, gestionan la fertilidad y controlan tanto embarazos de bajo como alto riesgo para garantizar la seguridad de la madre y el feto. ', '2026-02-01 06:49:07', '2026-02-01 06:49:07'),
(6, 'Pedriatría', 'especialista de la salud encargado del cuidado integral de bebés, niños y adolescentes hasta los 18-21 años. Diagnostica, trata y previene enfermedades físicas, mentales y de desarrollo, además de realizar controles de \"niño sano\", administrar vacunas y asesorar en nutrición y crecimiento. ', '2026-02-01 06:49:43', '2026-02-01 06:49:43'),
(7, 'Dermatología', 'especialista capacitado para diagnosticar, tratar y prevenir enfermedades de la piel, cabello, uñas y mucosas, incluyendo condiciones crónicas, infecciones y cáncer. Además de la atención clínica, realizan procedimientos quirúrgicos, estéticos y estudios especializados (como biopsias) para garantizar la salud del órgano más grande del cuerpo. ', '2026-02-01 06:50:17', '2026-02-01 06:50:17'),
(8, 'Odontología', 'es un profesional de la salud capacitado para la prevención, diagnóstico y tratamiento de enfermedades bucodentales, abarcando dientes, encías, lengua y estructuras mandibulares. Realiza limpiezas, obturaciones, extracciones y mejora la estética y función dental para asegurar la salud oral integral de los pacientes. ', '2026-02-01 06:50:57', '2026-02-01 06:50:57'),
(9, 'Psiquiatría', 'es un profesional de la medicina especializado en el diagnóstico, tratamiento y prevención de enfermedades mentales, emocionales y conductuales. A diferencia de otros profesionales de la salud mental, el psiquiatra tiene formación médica, lo que le permite entender la conexión entre los problemas de salud física y mental, recetar fármacos y solicitar exámenes médicos. ', '2026-02-01 06:51:30', '2026-02-01 06:51:30'),
(10, 'Psicologo Clínico', 'es un profesional de la salud mental especializado en evaluar, diagnosticar, tratar y prevenir trastornos mentales, emocionales y de conducta. Utiliza terapias basadas en evidencia, como la cognitivo-conductual, para mejorar el bienestar y la calidad de vida de los pacientes, trabajando en entornos sanitarios o de consulta privada. ', '2026-02-01 06:52:20', '2026-02-01 06:52:33'),
(11, 'Psicología Social', 'es un profesional de la salud mental que investiga e interviene sobre cómo el entorno social, la cultura y las interacciones grupales influyen en la conducta, emociones y pensamientos individuales. Diseña estrategias para mejorar el bienestar comunitario, gestionar conflictos y abordar problemas sociales como la discriminación o la violencia. ', '2026-02-01 06:53:11', '2026-02-01 06:53:11'),
(12, 'Podología - Quiropedia', 'profesional de la salud especializado en el diagnóstico y tratamiento de las enfermedades y alteraciones de los pies. La quiropodia es su tratamiento clínico principal, enfocado en el cuidado, prevención y alivio terapéutico de patologías dérmicas y ungueales, como callosidades, uñas encarnadas o durezas. ', '2026-02-01 06:54:35', '2026-02-01 06:54:35'),
(13, 'Plasma', NULL, '2026-02-01 06:55:17', '2026-02-01 06:55:17'),
(14, 'Pie Diabetico', 'El médico especialista en pie diabético (generalmente endocrinólogo, angiólogo/cirujano vascular o podólogo) evalúa, previene y trata las complicaciones en los pies causadas por la diabetes, como úlceras, infecciones y neuropatía. Su labor incluye la exploración vascular y neurológica, desbridamiento de heridas, control metabólico y educación para prevenir amputaciones. ', '2026-02-01 06:56:02', '2026-02-01 06:56:02'),
(15, 'Electros', 'El médico que realiza e interpreta electros (electrocardiogramas) es generalmente un cardiólogo o un médico capacitado que analiza la actividad eléctrica cardíaca mediante electrodos colocados en pecho y extremidades. Utilizan esta prueba no invasiva para diagnosticar arritmias, infartos, ritmo cardíaco anormal y problemas estructurales. ', '2026-02-01 06:56:47', '2026-02-01 06:56:47'),
(16, 'Laboratorio', 'es el profesional de la salud responsable de analizar muestras biológicas (sangre, tejidos, fluidos) utilizando tecnología sofisticada para diagnosticar, tratar y prevenir enfermedades. Su labor es fundamental, ya que el 70%-80% de las decisiones médicas se basan en sus resultados. ', '2026-02-01 06:57:33', '2026-02-01 06:57:33'),
(17, 'Nefrología', 'médico especialista en medicina interna enfocado en el diagnóstico, tratamiento y manejo integral de las enfermedades renales, incluyendo la insuficiencia renal crónica y aguda. Se encarga del cuidado de los riñones, gestión de diálisis (hemodiálisis/diálisis peritoneal), trasplante renal y control de la hipertensión arterial relacionada. ', '2026-02-01 06:58:05', '2026-02-01 06:58:05'),
(18, 'Psicopedagogía', 'El psicopedagogo es un profesional especializado en la intersección de la psicología y la educación, dedicado a evaluar, diagnosticar y tratar dificultades de aprendizaje en personas de todas las edades. Analiza factores cognitivos, emocionales y sociales para potenciar habilidades, mejorar el rendimiento escolar y fomentar la inclusión. ', '2026-02-01 06:58:54', '2026-02-01 06:58:54'),
(19, 'Ecografía', 'es un profesional de la salud especializado en utilizar ondas sonoras de alta frecuencia (ultrasonido) para generar imágenes en tiempo real de órganos, tejidos y flujo sanguíneo. Estos expertos operan equipos complejos para evaluar estructuras internas, identificar patologías y apoyar diagnósticos médicos en áreas como obstetricia, vascular, cardiología y tejidos blandos.', '2026-02-01 06:59:27', '2026-02-01 06:59:27'),
(20, 'Psicología Escolar', 'es una rama aplicada de la psicología que promueve la salud mental, el aprendizaje y el éxito académico de los estudiantes dentro del entorno educativo. Su objetivo es optimizar la enseñanza y el desarrollo integral, evaluando necesidades, interviniendo en dificultades de aprendizaje y fomentando relaciones saludables. ', '2026-02-01 07:00:03', '2026-02-01 07:00:03');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `migrations`
--

CREATE TABLE `migrations` (
  `id` int(10) UNSIGNED NOT NULL,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `migrations`
--

INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES
(1, '0001_01_01_000000_create_users_table', 1),
(2, '0001_01_01_000001_create_cache_table', 1),
(3, '0001_01_01_000002_create_jobs_table', 1),
(4, '2026_01_31_171429_create_patients_table', 1),
(5, '2026_01_31_171430_create_supplies_table', 1),
(6, '2026_01_31_171430_create_supply_movements_table', 1),
(7, '2026_01_31_171431_add_details_to_users_table', 1),
(8, '2026_01_31_171431_create_appointments_table', 1),
(9, '2026_01_31_171435_create_medical_histories_table', 1),
(10, '2026_01_31_211507_add_patient_id_to_supply_movements_table', 2),
(11, '2026_02_01_015629_create_cash_movements_table', 3),
(12, '2026_02_01_015637_add_payment_to_appointments_table', 3),
(13, '2026_02_01_024234_create_medical_specialties_table', 4),
(14, '2026_02_01_030647_create_doctor_specialty_table', 5),
(15, '2026_02_01_030654_create_doctor_profiles_table', 5),
(17, '2026_02_05_004101_create_especialidad_estudios_table', 6),
(18, '2026_02_12_000000_add_payment_method_to_appointments_table', 7),
(19, '2026_02_12_000001_cleanup_unpaid_cash_movements', 8),
(20, '2026_02_12_000002_add_payment_method_to_cash_movements_table', 9),
(21, '2026_09_30_000000_add_foreign_key_indexes_for_pgsql', 10),
(22, '2026_09_30_000001_add_is_active_to_users_table', 11),
(23, '2026_11_26_000001_add_documents_to_medical_histories', 12),
(25, '2026_11_26_000002_create_supply_batches_and_orders', 13),
(26, '2026_12_15_000001_create_consulting_rooms_tables', 14),
(27, '2026_12_15_000002_add_secondary_phone_to_doctor_profiles', 15),
(28, '2026_12_15_000003_merge_contiguous_consulting_room_assignments', 16),
(29, '2026_12_15_000004_add_classification_to_supplies_table', 17),
(30, '2026_12_15_000005_add_names_and_birth_date_to_patients_table', 18),
(31, '2026_12_16_000001_add_payment_to_supply_orders_table', 19),
(33, '2026_12_16_000002_create_staff_payroll_tables', 20);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `password_reset_tokens`
--

CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `patients`
--

CREATE TABLE `patients` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(255) NOT NULL,
  `first_names` varchar(255) DEFAULT NULL,
  `last_names` varchar(255) DEFAULT NULL,
  `dni` varchar(255) NOT NULL,
  `birth_date` date DEFAULT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `patients`
--

INSERT INTO `patients` (`id`, `name`, `first_names`, `last_names`, `dni`, `birth_date`, `phone`, `address`, `email`, `created_at`, `updated_at`) VALUES
(1, 'Hernán Jose Abreü Diaz', NULL, NULL, '541097', NULL, '02392256673', 'Casa 10. Urbanizacion Parque Tuy', 'patricio.charal@gmail.com', '2026-02-01 00:18:18', '2026-02-20 19:50:58'),
(2, 'Ingri Liendo', NULL, NULL, '6256104', NULL, '02392256747', 'casa 37, la rivera, sector la acequia', 'ingriliendo@gmail.com', '2026-02-01 01:27:11', '2026-02-01 01:27:11'),
(3, 'dalton vargas', NULL, NULL, '234523', NULL, '0414132112', 'cruz del calvario', NULL, '2026-02-03 06:53:30', '2026-02-03 06:53:30'),
(4, 'Hernan Jose Abreu Liendo', 'Hernan Jose', 'Abreu Liendo', 'V-16576717', '1986-07-11', NULL, NULL, NULL, '2026-12-15 20:16:13', '2026-12-15 20:16:13');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `prescription_items`
--

CREATE TABLE `prescription_items` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `medical_history_id` bigint(20) UNSIGNED NOT NULL,
  `supply_id` bigint(20) UNSIGNED DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `indications` varchar(255) DEFAULT NULL,
  `quantity` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `delivered_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `prescription_items`
--

INSERT INTO `prescription_items` (`id`, `medical_history_id`, `supply_id`, `name`, `indications`, `quantity`, `delivered_at`, `delivered_by`, `created_at`, `updated_at`) VALUES
(3, 5, 4, 'atamel', '1 cada 8 horas', 1, '2026-11-26 23:46:21', 1, '2026-11-26 23:33:25', '2026-11-26 23:46:21');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `sessions`
--

CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `payload` longtext NOT NULL,
  `last_activity` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `sessions`
--

INSERT INTO `sessions` (`id`, `user_id`, `ip_address`, `user_agent`, `payload`, `last_activity`) VALUES
('5rRR7RvP1FxLZLJPmT5XFFZi4d5D7I1dE44PRnbD', 1, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoidDNqTGJPaHhhTFdUNHpUemRmMHd3VDZ1TFM0QmNxSHNnU0Q5Zm5OOSI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MzE6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9kYXNoYm9hcmQiO3M6NToicm91dGUiO3M6OToiZGFzaGJvYXJkIjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1797448615);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `staff_members`
--

CREATE TABLE `staff_members` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `dni` varchar(255) DEFAULT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `position` varchar(255) NOT NULL,
  `category` varchar(255) NOT NULL DEFAULT 'collaborator',
  `pay_frequency` varchar(255) NOT NULL DEFAULT 'biweekly',
  `base_salary` decimal(12,2) NOT NULL DEFAULT 0.00,
  `consultation_percentage` decimal(5,2) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `staff_members`
--

INSERT INTO `staff_members` (`id`, `user_id`, `name`, `dni`, `phone`, `position`, `category`, `pay_frequency`, `base_salary`, `consultation_percentage`, `is_active`, `created_at`, `updated_at`) VALUES
(2, 3, 'Recepción', NULL, NULL, 'Recepcionista', 'collaborator', 'biweekly', 0.00, NULL, 1, '2026-12-16 22:39:23', '2026-12-16 22:39:23'),
(4, 7, 'Lixfe Salazar', '25322627', '04142148226', 'Enfermera', 'collaborator', 'biweekly', 0.00, NULL, 1, '2026-12-16 22:39:23', '2026-12-16 22:39:23'),
(5, 11, 'Yrianilviz Colmenarez', '6414656', '04141408476', 'Vicepresidente', 'directive', 'monthly', 0.00, NULL, 1, '2026-12-16 22:39:23', '2026-12-16 23:07:12'),
(6, 19, 'Medico Juan', '343434', '234523', 'Médico', 'medical', 'daily', 0.00, NULL, 1, '2026-12-16 22:39:23', '2026-12-16 22:39:23'),
(7, 42, 'Medico Pedro', '3453453', '34545', 'Médico', 'medical', 'daily', 0.00, NULL, 1, '2026-12-16 22:39:23', '2026-12-16 22:39:23'),
(8, 43, 'yadira', '987654', NULL, 'Médico', 'medical', 'daily', 0.00, NULL, 1, '2026-12-16 22:39:23', '2026-12-16 22:39:23');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `staff_payments`
--

CREATE TABLE `staff_payments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `staff_member_id` bigint(20) UNSIGNED NOT NULL,
  `type` varchar(255) NOT NULL,
  `period_start` date DEFAULT NULL,
  `period_end` date DEFAULT NULL,
  `base_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `consultation_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `consultation_total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `consultation_percentage` decimal(5,2) DEFAULT NULL,
  `commission_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `bonus_total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `deduction_total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `advances_total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `net_amount` decimal(12,2) NOT NULL,
  `payment_method` varchar(255) DEFAULT NULL,
  `payment_reference` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `date` date NOT NULL,
  `settled_payment_id` bigint(20) UNSIGNED DEFAULT NULL,
  `cash_movement_id` bigint(20) UNSIGNED DEFAULT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `staff_payment_items`
--

CREATE TABLE `staff_payment_items` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `staff_payment_id` bigint(20) UNSIGNED NOT NULL,
  `kind` varchar(255) NOT NULL,
  `description` varchar(255) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `supplies`
--

CREATE TABLE `supplies` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(255) NOT NULL,
  `type` varchar(30) DEFAULT NULL,
  `active_ingredient` varchar(255) DEFAULT NULL,
  `strength` decimal(10,2) DEFAULT NULL,
  `strength_unit` varchar(10) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 0,
  `min_stock` int(10) UNSIGNED NOT NULL DEFAULT 10,
  `expiration_date` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `supplies`
--

INSERT INTO `supplies` (`id`, `name`, `type`, `active_ingredient`, `strength`, `strength_unit`, `description`, `quantity`, `min_stock`, `expiration_date`, `created_at`, `updated_at`) VALUES
(1, 'Gasas', 'medical_supply', NULL, NULL, NULL, 'Gasa Esteril', 18, 10, '2027-12-31', '2026-02-01 00:25:23', '2026-12-15 18:22:39'),
(2, 'Inyectadoras', 'medical_supply', NULL, NULL, NULL, 'jeringas 10ml', 20, 10, '2027-12-31', '2026-02-01 00:41:27', '2026-12-15 18:22:50'),
(3, 'Alcohol Absoluto', 'medical_supply', NULL, NULL, NULL, 'alcohol 90%', 4, 10, '2026-12-31', '2026-02-01 00:50:52', '2026-12-15 18:21:55'),
(4, 'atamel', 'medication', 'Acetaminofen', 500.00, 'mg', 'acetaminofen 500mg', 8, 10, '2025-12-31', '2026-02-01 01:38:02', '2026-12-15 18:22:15'),
(5, 'Guantes Esteriles', 'medical_supply', NULL, NULL, NULL, 'una caja de 20 Guantes', 20, 10, '2025-12-31', '2026-02-01 01:52:11', '2026-12-15 18:22:44'),
(6, 'algodones', 'medical_supply', NULL, NULL, NULL, 'caja', 60, 10, '2028-12-31', '2026-02-03 06:58:09', '2026-12-15 18:22:01'),
(7, 'Sutura', 'surgical_material', NULL, NULL, NULL, 'sutura 10', 0, 10, '2026-02-19', '2026-02-20 19:14:51', '2026-12-15 18:22:58'),
(11, 'caja de lapicero', 'consumable', NULL, NULL, NULL, NULL, 0, 10, NULL, '2026-12-16 22:00:10', '2026-12-16 22:00:10'),
(12, 'hojas blancas tamaño carta', 'consumable', NULL, NULL, NULL, NULL, 1, 10, NULL, '2026-12-16 22:07:08', '2026-12-16 22:07:36');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `supply_batches`
--

CREATE TABLE `supply_batches` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `supply_id` bigint(20) UNSIGNED NOT NULL,
  `lot_number` varchar(255) DEFAULT NULL,
  `expiration_date` date DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `supply_batches`
--

INSERT INTO `supply_batches` (`id`, `supply_id`, `lot_number`, `expiration_date`, `quantity`, `created_at`, `updated_at`) VALUES
(1, 1, NULL, '2027-12-31', 18, '2026-11-27 00:51:32', '2026-11-27 00:51:32'),
(2, 2, NULL, '2027-12-31', 20, '2026-11-27 00:51:32', '2026-11-27 00:51:32'),
(3, 3, NULL, '2026-12-31', 4, '2026-11-27 00:51:32', '2026-11-27 00:51:32'),
(4, 4, NULL, '2025-12-31', 8, '2026-11-27 00:51:32', '2026-11-27 00:51:32'),
(5, 5, NULL, '2025-12-31', 20, '2026-11-27 00:51:32', '2026-11-27 00:51:32'),
(6, 6, NULL, '2028-12-31', 60, '2026-11-27 00:51:32', '2026-11-27 00:51:32'),
(7, 12, NULL, NULL, 1, '2026-12-16 22:07:36', '2026-12-16 22:07:36');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `supply_movements`
--

CREATE TABLE `supply_movements` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `supply_id` bigint(20) UNSIGNED NOT NULL,
  `patient_id` bigint(20) UNSIGNED DEFAULT NULL,
  `type` varchar(255) NOT NULL,
  `quantity` int(11) NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `date` date NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `supply_order_id` bigint(20) UNSIGNED DEFAULT NULL,
  `supply_batch_id` bigint(20) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `supply_movements`
--

INSERT INTO `supply_movements` (`id`, `supply_id`, `patient_id`, `type`, `quantity`, `reason`, `description`, `user_id`, `date`, `created_at`, `updated_at`, `supply_order_id`, `supply_batch_id`) VALUES
(2, 4, 3, 'out', 1, 'Entrega por récipe', 'Récipe N° 000005 - Dr(a). Super Administrador', 1, '2026-11-26', '2026-11-26 23:46:21', '2026-11-26 23:46:21', NULL, NULL),
(7, 12, NULL, 'in', 1, 'Compra', 'OE-000001 · Proveedor: libreria querido niño · Ref. 7654', 1, '2026-12-16', '2026-12-16 22:07:36', '2026-12-16 22:07:36', 2, 7);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `supply_orders`
--

CREATE TABLE `supply_orders` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `type` varchar(255) NOT NULL,
  `number` int(10) UNSIGNED NOT NULL,
  `reason` varchar(255) NOT NULL,
  `counterpart` varchar(255) DEFAULT NULL,
  `reference` varchar(255) DEFAULT NULL,
  `total_amount` decimal(12,2) DEFAULT NULL,
  `payment_method` varchar(255) DEFAULT NULL,
  `payment_reference` varchar(255) DEFAULT NULL,
  `cash_movement_id` bigint(20) UNSIGNED DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `date` date NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `supply_orders`
--

INSERT INTO `supply_orders` (`id`, `type`, `number`, `reason`, `counterpart`, `reference`, `total_amount`, `payment_method`, `payment_reference`, `cash_movement_id`, `notes`, `date`, `user_id`, `created_at`, `updated_at`) VALUES
(2, 'in', 1, 'compra', 'libreria querido niño', '7654', 5.00, 'Efectivo', NULL, 1, NULL, '2026-12-16', 1, '2026-12-16 22:07:36', '2026-12-16 22:07:36');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `supply_order_items`
--

CREATE TABLE `supply_order_items` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `supply_order_id` bigint(20) UNSIGNED NOT NULL,
  `supply_id` bigint(20) UNSIGNED NOT NULL,
  `supply_batch_id` bigint(20) UNSIGNED DEFAULT NULL,
  `lot_number` varchar(255) DEFAULT NULL,
  `expiration_date` date DEFAULT NULL,
  `quantity` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `supply_order_items`
--

INSERT INTO `supply_order_items` (`id`, `supply_order_id`, `supply_id`, `supply_batch_id`, `lot_number`, `expiration_date`, `quantity`, `created_at`, `updated_at`) VALUES
(3, 2, 12, 7, NULL, NULL, 1, '2026-12-16 22:07:36', '2026-12-16 22:07:36');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `users`
--

CREATE TABLE `users` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `role` varchar(255) NOT NULL DEFAULT 'doctor',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `phone` varchar(255) DEFAULT NULL,
  `dni` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `email_verified_at`, `password`, `remember_token`, `created_at`, `updated_at`, `role`, `is_active`, `phone`, `dni`) VALUES
(1, 'Super Administrador', 'admin@admin.com', NULL, '$2y$12$H03KvMfc/VuN4wRFPz7DcOcHZyuJjECC/lrK5ka.ISlE/MxY0nx4S', '29qlOO49iQvJWjhvvN0kqzgZhApTyFSG6e0JBluy6X42A44ZAtFvTj5E2Grg', '2026-02-01 00:00:51', '2026-11-26 23:02:16', 'super_admin', 1, '04141140982', '16576717'),
(3, 'Recepción', 'reception@admin.com', NULL, '$2y$12$tVL6zf5V28aNeLv9aHZ/.OigIij8rnnnGareInJE0hYIX4XYfDzCm', 'yuhyAZFRz5QzN5xxESCcQIBpWup7jvBubA0qahqixK693zASLpwVdAGcLIij', '2026-02-01 00:00:52', '2026-02-01 00:00:52', 'receptionist', 1, NULL, NULL),
(4, 'Hernan Abreu', 'herchino53@gmail.com', NULL, '$2y$12$ickDLb0Vq/4ji0WEoCiak.1UFf/LIkkA.Z4/gbDC4zV85PHwBS9ne', NULL, '2026-02-01 00:17:20', '2026-09-30 20:24:12', 'super_admin', 1, '04141140982', '16576717'),
(7, 'Lixfe Salazar', 'lixfecaridad@gmail.com', NULL, '$2y$12$fow0W2VyRSonmWmBQsGw8.dmW1OIl2/TZ2bqmJ4c8WCA0zkL6bh.S', NULL, '2026-02-01 01:37:04', '2026-09-30 19:29:44', 'nurse', 1, '04142148226', '25322627'),
(11, 'Yrianilviz Colmenarez', 'yrianilviz@gmail.com', NULL, '$2y$12$z61DUhvHw869/LdDc/VJnuOxFT7ujkbuSlpsqaIzTds6D1k/d2yOW', 'F9dUEnVfZ9jN5NMb5peZKCuAwE9C7WsjG6Co1qsEa6GEKMLRC3L08UzbKvES', '2026-09-30 18:39:18', '2026-12-16 23:07:12', 'admin', 1, '04141408476', '6414656'),
(19, 'Medico Juan', 'medico@gmail.com', NULL, '$2y$12$NWlmMm0Cx0B4W12auRQ6y.Kp4T2GQmlV8a60p98aCg2/2nIxoawGW', NULL, '2026-09-30 20:06:48', '2026-12-15 17:46:32', 'doctor', 1, '234523', '343434'),
(42, 'Medico Pedro', 'medico2@gmail.com', NULL, '$2y$12$a1MP7Xlr7fuUkrl/FM2yGOoDgD.LhpYITv2Ifvmfv26iCs40H7bSa', NULL, '2026-09-30 20:32:47', '2026-12-15 17:46:42', 'doctor', 1, '34545', '3453453'),
(43, 'yadira', 'yadira@gmail.com', NULL, '$2y$12$mNET6H6KPxAWJWidmQ.FCeWy73.iHmr3uFOaxy/mTuhiMgMKaeZTW', NULL, '2026-12-15 18:01:14', '2026-12-15 18:01:14', 'doctor', 1, NULL, '987654');

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `appointments`
--
ALTER TABLE `appointments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `appointments_patient_id_foreign` (`patient_id`),
  ADD KEY `appointments_doctor_id_foreign` (`doctor_id`);

--
-- Indices de la tabla `cache`
--
ALTER TABLE `cache`
  ADD PRIMARY KEY (`key`),
  ADD KEY `cache_expiration_index` (`expiration`);

--
-- Indices de la tabla `cache_locks`
--
ALTER TABLE `cache_locks`
  ADD PRIMARY KEY (`key`),
  ADD KEY `cache_locks_expiration_index` (`expiration`);

--
-- Indices de la tabla `cash_movements`
--
ALTER TABLE `cash_movements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `cash_movements_appointment_id_foreign` (`appointment_id`),
  ADD KEY `cash_movements_doctor_id_foreign` (`doctor_id`),
  ADD KEY `cash_movements_user_id_foreign` (`user_id`);

--
-- Indices de la tabla `consulting_rooms`
--
ALTER TABLE `consulting_rooms`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `consulting_rooms_name_unique` (`name`);

--
-- Indices de la tabla `consulting_room_assignments`
--
ALTER TABLE `consulting_room_assignments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `consulting_room_assignments_consulting_room_id_day_index` (`consulting_room_id`,`day`),
  ADD KEY `consulting_room_assignments_doctor_id_day_index` (`doctor_id`,`day`);

--
-- Indices de la tabla `doctor_profiles`
--
ALTER TABLE `doctor_profiles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `doctor_profiles_user_id_unique` (`user_id`);

--
-- Indices de la tabla `doctor_specialty`
--
ALTER TABLE `doctor_specialty`
  ADD PRIMARY KEY (`id`),
  ADD KEY `doctor_specialty_user_id_foreign` (`user_id`),
  ADD KEY `doctor_specialty_medical_specialty_id_foreign` (`medical_specialty_id`);

--
-- Indices de la tabla `especialidad_estudios`
--
ALTER TABLE `especialidad_estudios`
  ADD PRIMARY KEY (`id`),
  ADD KEY `especialidad_estudios_especialidad_id_foreign` (`especialidad_id`);

--
-- Indices de la tabla `failed_jobs`
--
ALTER TABLE `failed_jobs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`);

--
-- Indices de la tabla `jobs`
--
ALTER TABLE `jobs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `jobs_queue_index` (`queue`);

--
-- Indices de la tabla `job_batches`
--
ALTER TABLE `job_batches`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `medical_histories`
--
ALTER TABLE `medical_histories`
  ADD PRIMARY KEY (`id`),
  ADD KEY `medical_histories_patient_id_foreign` (`patient_id`),
  ADD KEY `medical_histories_doctor_id_foreign` (`doctor_id`);

--
-- Indices de la tabla `medical_history_attachments`
--
ALTER TABLE `medical_history_attachments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `medical_history_attachments_medical_history_id_foreign` (`medical_history_id`),
  ADD KEY `medical_history_attachments_uploaded_by_foreign` (`uploaded_by`);

--
-- Indices de la tabla `medical_specialties`
--
ALTER TABLE `medical_specialties`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `medical_specialties_name_unique` (`name`);

--
-- Indices de la tabla `migrations`
--
ALTER TABLE `migrations`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  ADD PRIMARY KEY (`email`);

--
-- Indices de la tabla `patients`
--
ALTER TABLE `patients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `patients_dni_unique` (`dni`);

--
-- Indices de la tabla `prescription_items`
--
ALTER TABLE `prescription_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `prescription_items_medical_history_id_foreign` (`medical_history_id`),
  ADD KEY `prescription_items_supply_id_foreign` (`supply_id`),
  ADD KEY `prescription_items_delivered_by_foreign` (`delivered_by`);

--
-- Indices de la tabla `sessions`
--
ALTER TABLE `sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sessions_user_id_index` (`user_id`),
  ADD KEY `sessions_last_activity_index` (`last_activity`);

--
-- Indices de la tabla `staff_members`
--
ALTER TABLE `staff_members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `staff_members_user_id_unique` (`user_id`);

--
-- Indices de la tabla `staff_payments`
--
ALTER TABLE `staff_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `staff_payments_settled_payment_id_foreign` (`settled_payment_id`),
  ADD KEY `staff_payments_cash_movement_id_foreign` (`cash_movement_id`),
  ADD KEY `staff_payments_user_id_foreign` (`user_id`),
  ADD KEY `staff_payments_staff_member_id_type_period_start_index` (`staff_member_id`,`type`,`period_start`);

--
-- Indices de la tabla `staff_payment_items`
--
ALTER TABLE `staff_payment_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `staff_payment_items_staff_payment_id_foreign` (`staff_payment_id`);

--
-- Indices de la tabla `supplies`
--
ALTER TABLE `supplies`
  ADD PRIMARY KEY (`id`),
  ADD KEY `supplies_type_index` (`type`);

--
-- Indices de la tabla `supply_batches`
--
ALTER TABLE `supply_batches`
  ADD PRIMARY KEY (`id`),
  ADD KEY `supply_batches_supply_id_expiration_date_index` (`supply_id`,`expiration_date`);

--
-- Indices de la tabla `supply_movements`
--
ALTER TABLE `supply_movements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `supply_movements_supply_id_foreign` (`supply_id`),
  ADD KEY `supply_movements_user_id_foreign` (`user_id`),
  ADD KEY `supply_movements_patient_id_foreign` (`patient_id`),
  ADD KEY `supply_movements_supply_order_id_foreign` (`supply_order_id`),
  ADD KEY `supply_movements_supply_batch_id_foreign` (`supply_batch_id`);

--
-- Indices de la tabla `supply_orders`
--
ALTER TABLE `supply_orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `supply_orders_type_number_unique` (`type`,`number`),
  ADD KEY `supply_orders_user_id_foreign` (`user_id`),
  ADD KEY `supply_orders_cash_movement_id_foreign` (`cash_movement_id`);

--
-- Indices de la tabla `supply_order_items`
--
ALTER TABLE `supply_order_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `supply_order_items_supply_order_id_foreign` (`supply_order_id`),
  ADD KEY `supply_order_items_supply_id_foreign` (`supply_id`),
  ADD KEY `supply_order_items_supply_batch_id_foreign` (`supply_batch_id`);

--
-- Indices de la tabla `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `users_email_unique` (`email`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `appointments`
--
ALTER TABLE `appointments`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT de la tabla `cash_movements`
--
ALTER TABLE `cash_movements`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de la tabla `consulting_rooms`
--
ALTER TABLE `consulting_rooms`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT de la tabla `consulting_room_assignments`
--
ALTER TABLE `consulting_room_assignments`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT de la tabla `doctor_profiles`
--
ALTER TABLE `doctor_profiles`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT de la tabla `doctor_specialty`
--
ALTER TABLE `doctor_specialty`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT de la tabla `especialidad_estudios`
--
ALTER TABLE `especialidad_estudios`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT de la tabla `failed_jobs`
--
ALTER TABLE `failed_jobs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `jobs`
--
ALTER TABLE `jobs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `medical_histories`
--
ALTER TABLE `medical_histories`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT de la tabla `medical_history_attachments`
--
ALTER TABLE `medical_history_attachments`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `medical_specialties`
--
ALTER TABLE `medical_specialties`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT de la tabla `migrations`
--
ALTER TABLE `migrations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=34;

--
-- AUTO_INCREMENT de la tabla `patients`
--
ALTER TABLE `patients`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT de la tabla `prescription_items`
--
ALTER TABLE `prescription_items`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `staff_members`
--
ALTER TABLE `staff_members`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT de la tabla `staff_payments`
--
ALTER TABLE `staff_payments`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `staff_payment_items`
--
ALTER TABLE `staff_payment_items`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `supplies`
--
ALTER TABLE `supplies`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT de la tabla `supply_batches`
--
ALTER TABLE `supply_batches`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT de la tabla `supply_movements`
--
ALTER TABLE `supply_movements`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT de la tabla `supply_orders`
--
ALTER TABLE `supply_orders`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `supply_order_items`
--
ALTER TABLE `supply_order_items`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `users`
--
ALTER TABLE `users`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=44;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `appointments`
--
ALTER TABLE `appointments`
  ADD CONSTRAINT `appointments_doctor_id_foreign` FOREIGN KEY (`doctor_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `appointments_patient_id_foreign` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `cash_movements`
--
ALTER TABLE `cash_movements`
  ADD CONSTRAINT `cash_movements_appointment_id_foreign` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `cash_movements_doctor_id_foreign` FOREIGN KEY (`doctor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `cash_movements_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Filtros para la tabla `consulting_room_assignments`
--
ALTER TABLE `consulting_room_assignments`
  ADD CONSTRAINT `consulting_room_assignments_consulting_room_id_foreign` FOREIGN KEY (`consulting_room_id`) REFERENCES `consulting_rooms` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `consulting_room_assignments_doctor_id_foreign` FOREIGN KEY (`doctor_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `doctor_profiles`
--
ALTER TABLE `doctor_profiles`
  ADD CONSTRAINT `doctor_profiles_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `doctor_specialty`
--
ALTER TABLE `doctor_specialty`
  ADD CONSTRAINT `doctor_specialty_medical_specialty_id_foreign` FOREIGN KEY (`medical_specialty_id`) REFERENCES `medical_specialties` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `doctor_specialty_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `especialidad_estudios`
--
ALTER TABLE `especialidad_estudios`
  ADD CONSTRAINT `especialidad_estudios_especialidad_id_foreign` FOREIGN KEY (`especialidad_id`) REFERENCES `medical_specialties` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `medical_histories`
--
ALTER TABLE `medical_histories`
  ADD CONSTRAINT `medical_histories_doctor_id_foreign` FOREIGN KEY (`doctor_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `medical_histories_patient_id_foreign` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `medical_history_attachments`
--
ALTER TABLE `medical_history_attachments`
  ADD CONSTRAINT `medical_history_attachments_medical_history_id_foreign` FOREIGN KEY (`medical_history_id`) REFERENCES `medical_histories` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `medical_history_attachments_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Filtros para la tabla `prescription_items`
--
ALTER TABLE `prescription_items`
  ADD CONSTRAINT `prescription_items_delivered_by_foreign` FOREIGN KEY (`delivered_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `prescription_items_medical_history_id_foreign` FOREIGN KEY (`medical_history_id`) REFERENCES `medical_histories` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `prescription_items_supply_id_foreign` FOREIGN KEY (`supply_id`) REFERENCES `supplies` (`id`) ON DELETE SET NULL;

--
-- Filtros para la tabla `staff_members`
--
ALTER TABLE `staff_members`
  ADD CONSTRAINT `staff_members_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Filtros para la tabla `staff_payments`
--
ALTER TABLE `staff_payments`
  ADD CONSTRAINT `staff_payments_cash_movement_id_foreign` FOREIGN KEY (`cash_movement_id`) REFERENCES `cash_movements` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `staff_payments_settled_payment_id_foreign` FOREIGN KEY (`settled_payment_id`) REFERENCES `staff_payments` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `staff_payments_staff_member_id_foreign` FOREIGN KEY (`staff_member_id`) REFERENCES `staff_members` (`id`),
  ADD CONSTRAINT `staff_payments_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Filtros para la tabla `staff_payment_items`
--
ALTER TABLE `staff_payment_items`
  ADD CONSTRAINT `staff_payment_items_staff_payment_id_foreign` FOREIGN KEY (`staff_payment_id`) REFERENCES `staff_payments` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `supply_batches`
--
ALTER TABLE `supply_batches`
  ADD CONSTRAINT `supply_batches_supply_id_foreign` FOREIGN KEY (`supply_id`) REFERENCES `supplies` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `supply_movements`
--
ALTER TABLE `supply_movements`
  ADD CONSTRAINT `supply_movements_patient_id_foreign` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `supply_movements_supply_batch_id_foreign` FOREIGN KEY (`supply_batch_id`) REFERENCES `supply_batches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `supply_movements_supply_id_foreign` FOREIGN KEY (`supply_id`) REFERENCES `supplies` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `supply_movements_supply_order_id_foreign` FOREIGN KEY (`supply_order_id`) REFERENCES `supply_orders` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `supply_movements_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Filtros para la tabla `supply_orders`
--
ALTER TABLE `supply_orders`
  ADD CONSTRAINT `supply_orders_cash_movement_id_foreign` FOREIGN KEY (`cash_movement_id`) REFERENCES `cash_movements` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `supply_orders_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Filtros para la tabla `supply_order_items`
--
ALTER TABLE `supply_order_items`
  ADD CONSTRAINT `supply_order_items_supply_batch_id_foreign` FOREIGN KEY (`supply_batch_id`) REFERENCES `supply_batches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `supply_order_items_supply_id_foreign` FOREIGN KEY (`supply_id`) REFERENCES `supplies` (`id`),
  ADD CONSTRAINT `supply_order_items_supply_order_id_foreign` FOREIGN KEY (`supply_order_id`) REFERENCES `supply_orders` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
