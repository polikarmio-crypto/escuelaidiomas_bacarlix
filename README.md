# Sistema de Gestión Académica — EIE

Sistema de la Escuela de Idiomas del Ejército (EIE - SACA CEDMIL). El proyecto se ejecuta mediante Docker Compose e incluye PostgreSQL (5FN), Laravel 11, Next.js y Quarkus.

---

## Equipo de Desarrollo y Asignación de Roles

A continuación se detalla el equipo de desarrollo, sus cuentas de GitHub, roles y responsabilidades en el proyecto:

| Integrante | Usuario de GitHub | Rol en el Proyecto | Rama Asignada | Responsabilidades y Módulos Principales |
| :--- | :--- | :--- | :---: | :--- |
| **Pablo Luis Medina Oroz** | [@polikarmio-crypto](https://github.com/polikarmio-crypto) | **Arquitectura Frontend, Seguridad de Acceso y Subsistema de Auditoría** | [Pablo](https://github.com/polikarmio-crypto/escuelaidiomas_bacarlix/tree/Pablo) | Arquitectura frontend Next.js, interfaz responsiva (`ContenedorPrincipal`, `VistaDividida`, `GraficosSistema`, `PantallaCarga`), navegación optimizada sub-segundo, login unificado con Google OAuth restringido exclusivamente al dominio institucional `@idiomas.ejercito.mil.bo` y verificación de usuario activo, vistas aisladas por rol sin errores `403`, paginación conectada a API, escala tipográfica global, módulo de Gestión de Personal y Roles (`Administrador`, `Jefe Académico`, `Cajero`, `Almacenero`), respaldos automáticos/manuales de BD (`./backups/`), soporte multipuerto PostgreSQL (`5432`/`5433`) y subsistema de logs por carpetas (`storage/logs/{auth, almacen, academico, cajas, api}`) y tabla `log_auditoria`. |
| **Arturo Wilder Figueredo Sanjinés** | [@figueredosanjinesarturowilder-0708](https://github.com/figueredosanjinesarturowilder-0708) | **Arquitectura Backend, Base de Datos y Gestión Académica** | [Arturo](https://github.com/polikarmio-crypto/escuelaidiomas_bacarlix/tree/Arturo) | Backend API RESTful en Laravel, modelos Eloquent, migraciones 5FN (`personal_administrativo` y estructura relacional), vistas seguras sin exposición de PII, paginación SQL por lotes (20 registros en BD / 10 por página), seeders PostgreSQL (`PersonalAdministrativoSeeder`), módulo académico, apertura automática y manual de gestiones con modo de solo lectura para gestiones pasadas, generación de Código Institucional EIE y consulta de credenciales por EIE o CI, rotación automática de docentes por idioma y carga lectiva, filtros por idioma en asignación de docentes y estudiantes a paralelos, y bajas lógicas (`deleted_at`) con reactivación desde auditoría. |
| **Ricardo Alexander Siles Rivero** | [@RicardoS2225](https://github.com/RicardoS2225) | **Módulo de Cajas, Recaudaciones, Almacén y Pruebas Unitarias** | [Ricardo](https://github.com/polikarmio-crypto/escuelaidiomas_bacarlix/tree/Ricardo) | Módulo de Cajas y Recaudaciones con transacciones atómicas contra condiciones de carrera en colas de atención y turnos, saneamiento de pagos y becas exentas (`0` y `null`), Almacén de Libros con control de inventario, bloqueo de órdenes de reposición duplicadas por producto y cálculo flexible de reposición basado en déficit real y lote EOQ, calificaciones con distinción de estudiante estrella por mejor promedio de cada idioma, pruebas unitarias con Mockito en Quarkus (`AnalyticsResourceMockitoTest`) y logs en archivo. |
| **Andre Sebastian Candia Ortiz** | [@AndreCandia0712](https://github.com/AndreCandia0712) | **Control de Asistencia, Modelos Numéricos y Microservicio Quarkus** | [Candia](https://github.com/polikarmio-crypto/escuelaidiomas_bacarlix/tree/Candia) | Módulo de Control Diario de Asistencia con botonera accesible (`P`, `F`, `A`, `L`), generador y visor de reportes oficiales en PDF con formato militar (`ModalReporte`) adaptado a impresión en blanco y negro y modo oscuro, modelos de proyección (Mínimos Cuadrados, Interpolación de Newton, Simplex, Capacidad de Aulas, Colas Erlang-C y Monitoreo Preventivo H3 conectado a datos reales con filtrado jerárquico por idioma, libro, paralelo y estudiante), microservicio reactivo Quarkus y orquestación con Docker Compose. |

---

## Guía de Consejos y Solución de Errores (Windows y Linux / CachyOS)

Para evitar problemas frecuentes entre los distintos sistemas operativos del equipo, seguir estas recomendaciones:

### A. Para Desarrolladores en Windows (PowerShell / CMD / Docker Desktop)

1. **Docker Desktop no inicia o da error de WSL 2:**
   - Asegurarse de tener la virtualización activada en la BIOS/UEFI (Intel VT-x o AMD-V).
   - Abrir PowerShell como Administrador y actualizar el subsistema:
     ```powershell
     wsl --update
     wsl --set-default-version 2
     ```
   - Reiniciar el equipo tras la instalación.

2. **Error de Fin de Línea (CRLF vs LF):**
   - En Windows, Git suele convertir automáticamente los saltos de línea a `CRLF`, lo que genera el error `/bin/sh^M: bad interpreter` al ejecutar comandos dentro de los contenedores Linux.
   - Para evitarlo, configurar Git con:
     ```powershell
     git config --global core.autocrlf input
     ```
   - Si un archivo de configuración o script da error de formato dentro del contenedor, en VS Code cambiar el fin de línea de `CRLF` a `LF` en la barra inferior derecha.

3. **Conflicto de Puertos en Windows (8000, 3000, 5432 ó 5433):**
   - Si un contenedor no levanta porque el puerto está ocupado (por ejemplo, Postgres local o IIS):
     ```powershell
     # Ver qué proceso usa el puerto 8000 o 3000
     Get-NetTCPConnection -LocalPort 8000 -ErrorAction SilentlyContinue
     Get-NetTCPConnection -LocalPort 3000 -ErrorAction SilentlyContinue

     # En CMD clásico:
     netstat -ano | findstr :8000
     # Matar el proceso por su PID
     taskkill /PID <NUMERO_PID> /F
     ```

4. **PostgreSQL se apaga al iniciar o error de puerto ocupado (5432 vs 5433):**
   - Ocurre si ya tienes un servicio de PostgreSQL local instalado en Windows corriendo en el puerto `5432`.
   - En el proyecto, `docker-compose.yml` expone simultáneamente los puertos **`5432:5432`** y **`5433:5432`** hacia el contenedor de PostgreSQL para evitar bloqueos y permitir conexión por cualquiera de los dos puertos.
   - Para conectarte desde herramientas externas (DBeaver, pgAdmin) si tienes Postgres local activo, apunta al puerto `5433`, mientras que internamente en Docker los servicios se comunican por el host `postgres` y el puerto estándar `5432`.

5. **El frontend de Next.js se apaga de golpe o no inicia en Docker:**
   - En Windows, a veces el volumen montado de `node_modules` causa conflicto de caché al compilar.
   - Para reconstruir la imagen del frontend ejecuta:
     ```powershell
     docker compose up -d --build frontend
     ```
   - O alternativamente, puedes correr el frontend directamente en tu máquina abriendo otra terminal (es más rápido y tiene hot-reload instantáneo):
     ```powershell
     cd frontend
     npm install
     npm run dev
     ```

6. **Error de conexión al migrar (`could not translate host name "postgres"` o `Connection refused`):**
   - Ocurre si ejecutas las migraciones inmediatamente después de `docker compose up -d` cuando la base de datos aún no ha terminado de inicializar su cluster.
   - Espera unos 5 a 10 segundos a que el contenedor `eie_postgres` esté en estado `healthy` y vuelve a ejecutar:
     ```powershell
     docker compose exec backend php artisan migrate --force
     ```

7. **Error de clave de cifrado en Laravel (`No application encryption key has been specified`):**
   - Si la aplicación muestra error de que falta el `APP_KEY`, genera la clave dentro del contenedor con:
     ```powershell
     docker compose exec backend php artisan key:generate --force
     ```

8. **Error al iniciar sesión con Google OAuth (`Acceso restringido` o fallo de callback):**
   - Verifica que en Google Cloud Console la URI de redirección autorizada sea `http://localhost:3000/api/auth/callback/google`.
   - El sistema bloquea cualquier cuenta cuyo dominio no sea exactamente `@idiomas.ejercito.mil.bo` o que no figure como usuario activo (`deleted_at IS NULL`) en PostgreSQL.

---

### B. Para Desarrolladores en Linux (Ubuntu, Debian, Fedora, Arch Linux / CachyOS)

1. **Docker requiere `sudo` para cada comando:**
   - Si al ejecutar comandos de Docker sale `permission denied while trying to connect to the Docker daemon socket`:
     ```bash
     sudo usermod -aG docker $USER
     newgrp docker
     ```
   - Verificar con `docker ps` sin usar `sudo`.

2. **El servicio Docker no está corriendo (muy común en CachyOS / Arch / Fedora):**
   - Iniciar y habilitar el daemon de Docker con systemd:
     ```bash
     sudo systemctl enable --now docker
     ```
   - Si se usa Docker Desktop en Linux, verificar que el servicio de Docker esté activo.

3. **Permisos de escritura en Laravel (`storage/`, `bootstrap/cache` y `backups/`):**
   - En Linux, los archivos creados por el contenedor pertenecen a `root` o a `www-data`. Si Laravel no puede escribir logs o respaldos SQL en `./backups/`:
     ```bash
     sudo chmod -R 777 backend/storage backend/bootstrap/cache backups
     ```

4. **Permisos de ejecución en el wrapper de Maven (`mvnw`):**
   - Si al ejecutar las pruebas o levantar Quarkus en Linux sale `./mvnw: Permission denied`:
     ```bash
     chmod +x quarkus/mvnw
     ```

5. **Liberar puertos ocupados en Linux:**
   - Identificar y terminar procesos usando los puertos del sistema:
     ```bash
     sudo ss -tulpn | grep -E ':(3000|8000|5432|5433|8080)'
     # Para matar el proceso directamente:
     sudo fuser -k 8000/tcp
     sudo fuser -k 3000/tcp
     ```

6. **Memoria insuficiente o compilación congelada de Next.js / Quarkus:**
   - En distros ligeras o laptops sin SWAP suficiente, la compilación de Next.js puede cerrarse con `Killed (signal 9)`.
   - Crear un archivo SWAP temporal de 4 GB:
     ```bash
     sudo fallocate -l 4G /swapfile
     sudo chmod 600 /swapfile
     sudo mkswap /swapfile
     sudo swapon /swapfile
     ```

7. **Error al cambiar de rama en Git (`maven-wrapper.jar` no se puede sobrescribir):**
   - Si al hacer `git checkout` sale error de que `quarkus/.mvn/wrapper/maven-wrapper.jar` no se puede desvincular o sobrescribir:
     ```bash
     git checkout -f <nombre-de-rama>
     ```

---

### C. Errores Críticos de Conexión Backend ↔ PostgreSQL y Sesión (Git Bash / Bash)

Si al levantar el proyecto en una máquina nueva aparecen errores `500`, `401` o el Dashboard muestra todos los contadores en `0`, aplica el arreglo correspondiente:

1. **`SQLSTATE[08006] connection to server at "127.0.0.1", port 5432 failed: Connection refused`:**
   - **Causa:** `backend/.env` quedó con `DB_HOST=127.0.0.1` en lugar del nombre del servicio Docker `postgres`.
   - **Solución:**
     ```bash
     sed -i 's/^DB_HOST=.*/DB_HOST=postgres/' backend/.env
     docker compose up -d --force-recreate backend
     docker exec eie_backend php artisan config:clear
     ```

2. **`FATAL: password authentication failed for user "postgres"`:**
   - **Causa:** La contraseña en `backend/.env` no coincide con la definida en el contenedor `eie_postgres`.
   - **Solución:**
     ```bash
     PG_DB=$(docker exec eie_postgres printenv POSTGRES_DB)
     PG_USER=$(docker exec eie_postgres printenv POSTGRES_USER)
     PG_PASS=$(docker exec eie_postgres printenv POSTGRES_PASSWORD)

     sed -i -E "s|^#?\s*DB_DATABASE=.*|DB_DATABASE=${PG_DB}|" backend/.env
     sed -i -E "s|^#?\s*DB_USERNAME=.*|DB_USERNAME=${PG_USER}|" backend/.env
     sed -i -E "s|^#?\s*DB_PASSWORD=.*|DB_PASSWORD=${PG_PASS}|" backend/.env

     docker compose up -d --force-recreate backend
     docker exec eie_backend php artisan config:clear
     ```

3. **`SQLSTATE[42P01]: Undefined table: 7 ERROR: relation "cache" does not exist`:**
   - **Causa:** `AuthController` almacena los tokens de sesión en la tabla `cache` de PostgreSQL y esta aún no fue creada en la instancia limpia.
   - **Solución:**
     ```bash
     docker exec eie_postgres psql -U postgres -d escuela_idiomas -c "
     CREATE TABLE IF NOT EXISTS cache (
         key VARCHAR(255) PRIMARY KEY,
         value TEXT NOT NULL,
         expiration INTEGER NOT NULL
     );
     CREATE TABLE IF NOT EXISTS cache_locks (
         key VARCHAR(255) PRIMARY KEY,
         owner VARCHAR(255) NOT NULL,
         expiration INTEGER NOT NULL
     );"
     ```

4. **El Dashboard muestra `0` en los KPIs o aparecen errores `401` / `403` tras levantar el sistema:**
   - **Causa:** Se inició sesión en el navegador antes de que `eie_backend` terminara de conectar con PostgreSQL, quedando un token inválido o expirado en caché.
   - **Solución:** En `http://localhost:3000`, haz clic en **Cerrar Sesión** (o abre una pestaña de incógnito `Ctrl + Shift + N`) y vuelve a iniciar sesión con las credenciales de prueba.

5. **Reinicio limpio total (si la base de datos quedó corrupta o con migraciones a medias):**
   - **Advertencia:** Elimina los volúmenes locales de PostgreSQL y reconstruye toda la base desde cero.
     ```bash
     docker compose down -v
     docker compose up -d --build
     sleep 10
     docker exec eie_backend php artisan migrate --seed --force
     ```

---

## Requisitos de Instalación

- Docker Desktop (Windows) o Docker Engine con Docker Compose (Linux).
- Git para clonar el repositorio.

No es necesario instalar PHP, Composer, Node.js, npm, Java ni Maven en el equipo: cada servicio utiliza su propio contenedor.

## 1. Descargar el proyecto

```bash
git clone [https://github.com/polikarmio-crypto/escuelaidiomas_bacarlix.git](https://github.com/polikarmio-crypto/escuelaidiomas_bacarlix.git)
cd escuelaidiomas_bacarlix
```

## 2. Configurar el entorno

Crea los archivos de entorno a partir de sus plantillas de ejemplo (en la raíz, `backend/` y `frontend/`):

**Windows (PowerShell):**

```powershell
Copy-Item .env.example .env -ErrorAction SilentlyContinue
Copy-Item backend\.env.example backend\.env -ErrorAction SilentlyContinue
Copy-Item frontend\.env.example frontend\.env.local -ErrorAction SilentlyContinue
```

**Linux / macOS / Git Bash:**

```bash
cp -n .env.example .env 2>/dev/null || true
cp -n backend/.env.example backend/.env
cp -n frontend/.env.example frontend/.env.local
```

Verifica que **`backend/.env`** apunte al contenedor `postgres` y coincida con la base de datos:

```env
DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=escuela_idiomas
DB_USERNAME=postgres
DB_PASSWORD=escuela_idiomas_2026
CACHE_STORE=database
SESSION_DRIVER=file
```

El archivo `docker-compose.yml` ya define valores predeterminados para `DB_USERNAME`, `DB_PASSWORD` y `NEXTAUTH_SECRET`. Para personalizarlos o habilitar Google OAuth (`GOOGLE_CLIENT_ID` y `GOOGLE_CLIENT_SECRET`), configura estas variables en `.env` antes de iniciar los contenedores. No publiques credenciales reales en Git.

## 3. Iniciar el sistema

Abre Docker Desktop (si utilizas Windows) o asegúrate de que el daemon de Docker esté iniciado (si utilizas Linux). Desde la carpeta raíz del proyecto, ejecuta:

```bash
docker compose up -d --build
```

Este comando construye las imágenes necesarias e inicia los cuatro servicios: `postgres`, `backend`, `frontend` y `quarkus`. La primera ejecución puede tardar varios minutos.

Comprueba su estado con:

```bash
docker compose ps
```

### Opción alternativa: descargar las imágenes precompiladas desde Docker Hub

Si no deseas compilar las imágenes localmente desde los `Dockerfile`, puedes descargar los contenedores precompilados desde Docker Hub para tener las imágenes listas en tu equipo:

```bash
docker pull postgres:16-alpine
docker pull p0likarmio/eie-backend:latest
docker pull p0likarmio/eie-frontend:latest
docker pull p0likarmio/eie-quarkus:latest
```

> **ADVERTENCIA CRÍTICA SOBRE LA BASE DE DATOS:**
> - Descarga las imágenes únicamente como método alternativo de obtención de contenedores; **NO** ejecutes el proyecto directamente apuntando a contenedores aislados de Docker Hub sin inicializar y montar tu volumen local `pgdata` y la carpeta `./backups/` definidos en `docker-compose.yml`, ya que podrías quedarte sin base de datos o perder los registros persistidos.
> - Después de descargar o actualizar las imágenes, levanta siempre el stack con `docker compose up -d` en la raíz del proyecto y verifica/migra tu base de datos local (`docker compose exec backend php artisan migrate --force`).

## 4. Preparar la base de datos

Cuando PostgreSQL (`healthy`) y Laravel estén iniciados, genera la clave de cifrado (si falta), ejecuta las migraciones y asegura las tablas de caché de tokens:

```bash
docker compose exec backend php artisan key:generate --force
docker compose exec backend php artisan migrate --force
```

Para cargar los datos iniciales (450 estudiantes, paralelos, evaluaciones y personal administrativo por roles):

```bash
docker compose exec backend php artisan db:seed --force
docker compose exec backend php artisan db:seed --class=PersonalAdministrativoSeeder --force
docker compose exec backend php artisan optimize:clear
```

> **Atención:** no utilices `migrate:fresh` sobre una base con información que quieras conservar, porque elimina las tablas antes de recrearlas.

## 5. Abrir la aplicación

| Servicio | Dirección desde el equipo |
| --- | --- |
| Aplicación web (Next.js) | http://localhost:3000 |
| API Laravel | http://localhost:8000 |
| Microservicio Quarkus | http://localhost:8080 |
| PostgreSQL | `localhost:5432` y `localhost:5433` (conexión simultánea desde DBeaver/pgAdmin) |

Dentro de la red Docker, Laravel y Quarkus se conectan a PostgreSQL usando el host `postgres` y el puerto `5432`.

## 6. Comandos útiles

```bash
# Ver estado de los contenedores
docker compose ps

# Consultar registros en tiempo real
docker compose logs -f

# Ver solo los registros de un servicio específico
docker compose logs -f backend
docker compose logs -f frontend

# Ejecutar respaldo manual de la base de datos hacia ./backups/
docker compose exec backend php artisan db:backup

# Reiniciar servicios
docker compose restart

# Reconstruir e iniciar después de cambios en Dockerfiles
docker compose up -d --build

# Detener contenedores (conserva los datos de postgres)
docker compose down
```

Para limpiar cachés de Laravel:

```bash
docker compose exec backend php artisan optimize:clear
```

## 7. Pruebas unitarias (Quarkus y Mockito)

Para ejecutar las pruebas unitarias del microservicio Quarkus:

**Windows (PowerShell):**

```powershell
cd quarkus
.\mvnw.cmd test
```

**Linux / macOS (Bash):**

```bash
cd quarkus
./mvnw test
```

O directamente mediante Docker:

```bash
docker compose exec quarkus ./mvnw test
```

Estas pruebas utilizan Mockito (`AnalyticsResourceMockitoTest.java`) para aislar los servicios y validar los endpoints analíticos de predicción y métodos numéricos sin depender de base de datos ni servicios externos.

## 8. Logs, respaldos y auditoría del sistema

Los logs y respaldos se almacenan de manera independiente según el módulo:

- **Backend (Laravel):** dentro de la carpeta `backend/storage/logs/`:
  - `auth/`: inicios de sesión y autenticación.
  - `academico/`: asignaciones de aulas, paralelos y rotación docente.
  - `cajas/`: cobro de aranceles y transacciones.
  - `almacen/`: movimientos de inventario y pedidos de libros.
  - `api/`: llamadas y respuestas a los endpoints.
- **Quarkus:** en el archivo `quarkus/logs/quarkus.log`.
- **Auditoría en base de datos:** en la tabla `log_auditoria` de PostgreSQL mediante el trigger `fn_auditoria_bd()` (incluyendo historial de bajas lógicas y reactivaciones).
- **Respaldos SQL:** almacenados automáticamente y bajo demanda en la carpeta `./backups/` (`backup_eie_YYYY-MM-DD_HH-mm-ss.sql`) y gestionables desde el módulo de Configuración.

Para ver los logs en tiempo real:

**Windows (PowerShell):**

```powershell
Get-Content backend\storage\logs\auth\auth.log -Wait -Tail 30
Get-Content quarkus\logs\quarkus.log -Wait -Tail 30
```

**Linux / macOS (Bash):**

```bash
tail -f backend/storage/logs/auth/auth.log
tail -f quarkus/logs/quarkus.log
```

## 9. Cuentas de prueba y gestión de personal por roles

El sistema cuenta con las siguientes cuentas base creadas en los seeders (contraseña por defecto: `Password123!`), además del módulo **Personal y Roles** (`/personal`) desde el cual el `Administrador` y el `Jefe Académico` pueden registrar, editar o dar de baja lógica al personal directivo y operativo (para ingreso con Google OAuth se valida el dominio institucional `@idiomas.ejercito.mil.bo`):

| Correo | Rol | Descripción y Alcance |
| --- | --- | --- |
| `admin.mendez@ejercito.mil.bo` | `ADMIN` | Administrador principal (`Cnl. DAEN. Roberto Méndez Silva`) con acceso total al sistema, respaldos y auditoría |
| `jef.banzer@ejercito.mil.bo` | `JEFE_ACADEMICO` | Jefe académico (`Tcnl. DEM. Hugo Banzer Rivera`), apertura de paralelos, rotaciones docentes y gestión de personal operativo |
| `sec.morales@ejercito.mil.bo` | `SECRETARIA` | Secretaría académica (`Sgto. 1ro. Patricia Morales Guzmán`), registro estudiantil, inscripciones y consulta académica |
| `doc.rios@ejercito.mil.bo` | `DOCENTE` | Docente (`Cap. Fernando Ríos Torrico`), solo ve sus propios paralelos, asistencia, calificaciones y analítica docente |
| `caj.choquehuanca@ejercito.mil.bo` | `CAJERO` | Cajero (`Sof. My. David Choquehuanca`), atención de ventanilla en cola FIFO, arqueos y cobro de aranceles |
| `alm.justiniano@ejercito.mil.bo` | `ALMACENERO` | Encargado de almacén (`Sgto. 2do. Marcelo Justiniano`), inventario, alertas ROP y órdenes de reposición |
| `est.mamani@ejercito.mil.bo` | `ESTUDIANTE` | Estudiante (`Cad. Carlos Fernando Mamani`), calificaciones, distinciones, inscripciones y turnos en caja |