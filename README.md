# Práctica Docker - Aplicación Full Stack

Este proyecto es una aplicación full stack (PHP + Vue.js) contenedorizada con Docker, incluyendo una base de datos MySQL y phpMyAdmin para administración.

## 📋 Tabla de Contenidos

- [Estructura del Proyecto](#estructura-del-proyecto)
- [Dockerfiles](#dockerfiles)
  - [Backend Dockerfile](#backend-dockerfile)
  - [Frontend Dockerfile](#frontend-dockerfile)
- [Docker Compose](#docker-compose)
- [Configuración de Puertos](#configuración-de-puertos)
- [Uso](#uso)
- [Configuración de la Base de Datos](#configuración-de-la-base-de-datos)

---

## 🗂️ Estructura del Proyecto

```
PracticaDocker/
│
├── backend/                    # Aplicación PHP
│   ├── Dockerfile             # Dockerfile del backend
│   ├── config.php             # Configuración de base de datos
│   ├── index.php              # Endpoint principal API
│   ├── items.php              # Funciones CRUD
│   └── wait-for-it.sh         # Script para esperar MySQL
│
├── frontend/                   # Aplicación Vue.js
│   ├── Dockerfile             # Dockerfile del frontend
│   ├── package.json           # Dependencias Node.js
│   └── src/                   # Código fuente Vue
│
├── mysql-init/                 # Scripts de inicialización
│   └── init.sql               # Script SQL para crear DB y tablas
│
└── docker-compose.yml          # Orquestación de servicios
```

---

## 🐳 Dockerfiles

### Backend Dockerfile

**Ubicación:** `backend/Dockerfile`

Este Dockerfile crea una imagen para el backend PHP con Apache.

#### Proceso de creación:

```dockerfile
FROM php:8.2-apache
```
- **Línea 1:** Usa la imagen oficial de PHP 8.2 con Apache como base
- Esta imagen ya incluye Apache configurado para PHP

```dockerfile
RUN docker-php-ext-install mysqli pdo pdo_mysql
```
- **Línea 3:** Instala las extensiones PHP necesarias para conectarse a MySQL:
  - `mysqli`: Extensión MySQL mejorada
  - `pdo`: PHP Data Objects (abstracción de base de datos)
  - `pdo_mysql`: Driver PDO específico para MySQL

```dockerfile
RUN apt-get update && apt-get install -y bash netcat-openbsd && rm -rf /var/lib/apt/lists/*
```
- **Línea 5:** Actualiza el sistema e instala herramientas necesarias:
  - `bash`: Shell necesario para ejecutar scripts
  - `netcat-openbsd`: Herramienta de red necesaria para `wait-for-it.sh`
  - `rm -rf /var/lib/apt/lists/*`: Limpia la caché de apt para reducir el tamaño de la imagen

```dockerfile
COPY wait-for-it.sh /usr/bin/wait-for-it
RUN chmod +x /usr/bin/wait-for-it
```
- **Líneas 7-9:** Copia el script `wait-for-it.sh` al contenedor y le da permisos de ejecución
- Este script espera a que MySQL esté listo antes de iniciar Apache

```dockerfile
COPY . /var/www/html/
```
- **Línea 11:** Copia todo el código PHP al directorio web de Apache

```dockerfile
EXPOSE 80
```
- **Línea 13:** Expone el puerto 80 (puerto HTTP estándar de Apache)

---

### Frontend Dockerfile

**Ubicación:** `frontend/Dockerfile`

Este Dockerfile utiliza un enfoque **multi-stage build** para optimizar el tamaño de la imagen final.

#### Proceso de creación (Multi-Stage):

**Stage 1: Instalación de dependencias**

```dockerfile
FROM node:18 AS deps
```
- **Línea 3:** Usa Node.js 18 como imagen base para la primera etapa
- El alias `AS deps` permite referenciar esta etapa más adelante

```dockerfile
WORKDIR /app
```
- **Línea 5:** Establece `/app` como directorio de trabajo

```dockerfile
COPY package*.json ./
RUN npm install
```
- **Líneas 7-9:** 
  - Copia solo los archivos `package.json` y `package-lock.json`
  - Instala todas las dependencias (esto se cachea si los package.json no cambian)

**Stage 2: Imagen final optimizada**

```dockerfile
FROM node:18-alpine
```
- **Línea 13:** Usa Node.js 18 con Alpine Linux (imagen mucho más ligera)
- Alpine reduce significativamente el tamaño de la imagen

```dockerfile
WORKDIR /app
```
- **Línea 15:** Establece el directorio de trabajo

```dockerfile
COPY --from=deps /app/node_modules ./node_modules
```
- **Línea 17:** Copia **solo** los `node_modules` de la etapa anterior
- Esto evita tener que instalar dependencias en la imagen Alpine

```dockerfile
COPY . .
```
- **Línea 19:** Copia todo el código fuente del frontend

```dockerfile
EXPOSE 8080
CMD ["npm", "run", "serve"]
```
- **Líneas 21-23:** 
  - Expone el puerto 8080 (puerto usado por Vue CLI)
  - Define el comando por defecto para ejecutar el servidor de desarrollo

#### ¿Por qué Multi-Stage?

- **Reduce el tamaño:** La imagen final solo contiene lo necesario para ejecutar
- **Mejora la seguridad:** Menos paquetes = menos vulnerabilidades potenciales
- **Optimiza el build:** Las dependencias se instalan en una imagen completa, pero la final es Alpine (muy ligera)

---

## 🐙 Docker Compose

**Ubicación:** `docker-compose.yml`

Este archivo orquesta todos los servicios de la aplicación.

### Versión y estructura básica:

```yaml
version: '3.8'
```
- Define la versión del formato de docker-compose

### Servicios definidos:

#### 1. MySQL (`mysql`)

```yaml
mysql:
  image: mysql:8.0
  container_name: mysql_contenidor
  restart: always
  environment:
    MYSQL_ROOT_PASSWORD: root
    MYSQL_DATABASE: elementos
  volumes:
    - mysql_data:/var/lib/mysql
    - ./mysql-init/init.sql:/docker-entrypoint-initdb.d/init.sql
  networks:
    - app-network
```

**Explicación:**
- **Imagen:** MySQL versión 8.0
- **Restart:** Siempre reinicia si el contenedor se detiene
- **Variables de entorno:**
  - `MYSQL_ROOT_PASSWORD`: Contraseña del usuario root
  - `MYSQL_DATABASE`: Crea automáticamente la base de datos "elementos"
- **Volúmenes:**
  - `mysql_data`: Volumen persistente para los datos de MySQL
  - `./mysql-init/init.sql`: Script SQL que se ejecuta al inicializar (crea tablas)
- **Red:** Conectado a la red personalizada `app-network`

#### 2. Backend (`backend`)

```yaml
backend:
  build: ./backend
  container_name: backend_contenidor
  depends_on:
    - mysql
  command: ["/usr/bin/wait-for-it", "mysql_contenidor:3306", "--timeout=30", "--", "apache2-foreground"]
  ports:
    - "8000:80"
  environment:
    DB_HOST: mysql_contenidor
    DB_USER: root
    DB_PASS: root
    DB_NAME: elementos
  networks:
    - app-network
```

**Explicación:**
- **Build:** Construye la imagen usando el Dockerfile en `./backend`
- **depends_on:** Espera a que MySQL esté listo antes de iniciar
- **command:** 
  - Usa `wait-for-it` para esperar a que MySQL acepte conexiones
  - Timeout de 30 segundos
  - Luego ejecuta `apache2-foreground`
- **Puertos:** Mapea puerto 8000 del host al 80 del contenedor
- **Variables de entorno:** Configuración de conexión a la base de datos

#### 3. Frontend (`frontend`)

```yaml
frontend:
  build: ./frontend
  container_name: frontend_contenidor
  depends_on:
    - backend
  ports:
    - "8080:8080"
  networks:
    - app-network
  environment:
    - CHOKIDAR_USEPOLLING=true
```

**Explicación:**
- **Build:** Construye desde `./frontend`
- **depends_on:** Espera a que el backend esté listo
- **Puertos:** Mapea 8080:8080
- **CHOKIDAR_USEPOLLING:** Necesario en Docker para que Vue detecte cambios en archivos

#### 4. phpMyAdmin (`phpmyadmin`)

```yaml
phpmyadmin:
  image: phpmyadmin/phpmyadmin
  container_name: adminMySQL_contenidor
  depends_on:
    - mysql
  environment:
    PMA_HOST: mysql_contenidor
    PMA_PORT: 3306
    PMA_USER: root
    PMA_PASSWORD: root
  ports:
    - "8082:80"
  networks:
    - app-network
```

**Explicación:**
- **Imagen:** Usa la imagen oficial de phpMyAdmin
- **Variables de entorno:** Configuración para conectarse a MySQL
- **Puertos:** Mapea 8082:80 (puerto cambiado para evitar conflictos)

### Redes y Volúmenes:

```yaml
volumes:
  mysql_data:

networks:
  app-network:
    driver: bridge
```

- **volumes:** Define volúmenes persistentes (los datos de MySQL se mantienen)
- **networks:** Crea una red bridge para que los contenedores se comuniquen

---

## 🔌 Configuración de Puertos

### Resolución de Conflictos

Originalmente, phpMyAdmin estaba configurado para usar el puerto **8081**, pero este puerto ya estaba siendo utilizado por otro servicio (`mongo-exp`).

### Cambio Realizado:

**Antes:**
```yaml
phpmyadmin:
  ports:
    - "8081:80"  # ❌ Conflicto con mongo-exp
```

**Después:**
```yaml
phpmyadmin:
  ports:
    - "8082:80"  # ✅ Sin conflictos
```

### Tabla de Puertos Final:

| Servicio | Puerto Host | Puerto Contenedor | URL de Acceso |
|----------|-------------|-------------------|---------------|
| **Backend** | 8000 | 80 | http://localhost:8000 |
| **Frontend** | 8080 | 8080 | http://localhost:8080 |
| **phpMyAdmin** | 8082 | 80 | http://localhost:8082 |
| **MySQL** | - | 3306 | (solo interno) |

### Verificación de Puertos en Uso:

Si necesitas verificar qué puertos están en uso en tu sistema:

**Windows (PowerShell):**
```powershell
netstat -ano | findstr :PUERTO
```

**Linux/Mac:**
```bash
lsof -i :PUERTO
```

---

## 🚀 Uso

### Prerrequisitos

- Docker Desktop instalado y ejecutándose
- Docker Compose (incluido en Docker Desktop)

### Comandos Principales

#### 1. Construir las imágenes

```bash
docker-compose build
```

Este comando:
- Construye el Dockerfile del backend
- Construye el Dockerfile del frontend
- Descarga las imágenes de MySQL y phpMyAdmin

#### 2. Iniciar todos los servicios

```bash
docker-compose up -d
```

El flag `-d` ejecuta los contenedores en segundo plano (detached mode).

#### 3. Ver logs

```bash
# Todos los servicios
docker-compose logs -f

# Servicio específico
docker-compose logs -f backend
docker-compose logs -f frontend
docker-compose logs -f mysql
```

#### 4. Detener los servicios

```bash
docker-compose stop
```

#### 5. Detener y eliminar contenedores

```bash
docker-compose down
```

#### 6. Detener, eliminar contenedores y volúmenes

```bash
docker-compose down -v
```

⚠️ **Advertencia:** Esto eliminará todos los datos de la base de datos.

### Acceso a los Servicios

Una vez iniciados los contenedores:

- **Frontend:** http://localhost:8080
- **Backend API:** http://localhost:8000
- **phpMyAdmin:** http://localhost:8082
  - Usuario: `root`
  - Contraseña: `root`

---

## 🗄️ Configuración de la Base de Datos

### Inicialización Automática

Al crear el contenedor de MySQL por primera vez, se ejecuta automáticamente el script `mysql-init/init.sql` que:

1. Crea la base de datos `elementos` si no existe
2. Crea la tabla `items` con la siguiente estructura:

```sql
CREATE TABLE IF NOT EXISTS items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100),
    description TEXT
);
```

### Configuración en PHP

El archivo `backend/config.php` está configurado para usar variables de entorno cuando está en Docker:

```php
$host = getenv('DB_HOST') ?: 'localhost';
$dbname = getenv('DB_NAME') ?: 'elementos';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASS') ?: '';
```

Esto permite:
- **En Docker:** Usar las variables del `docker-compose.yml`
- **En XAMPP/Local:** Usar los valores por defecto

### Credenciales por Defecto

- **Usuario:** `root`
- **Contraseña:** `root`
- **Base de datos:** `elementos`
- **Host (Docker):** `mysql_contenidor`
- **Host (Local):** `localhost`

---

## 🔧 Troubleshooting

### El backend no se conecta a MySQL

1. Verifica que MySQL esté corriendo:
   ```bash
   docker-compose ps
   ```

2. Revisa los logs de MySQL:
   ```bash
   docker-compose logs mysql
   ```

3. Verifica que `wait-for-it.sh` esté funcionando:
   ```bash
   docker-compose logs backend
   ```

### Puerto ya en uso

Si recibes un error de que un puerto ya está en uso:

1. Identifica qué servicio está usando el puerto
2. Cambia el puerto en `docker-compose.yml`
3. Reinicia los contenedores

### Los cambios en el frontend no se reflejan

1. Verifica que `CHOKIDAR_USEPOLLING=true` esté en el docker-compose
2. Reconstruye la imagen:
   ```bash
   docker-compose build frontend
   docker-compose up -d frontend
   ```

---

## 📝 Notas Adicionales

- Los datos de MySQL se persisten en el volumen `mysql_data`
- El script `wait-for-it.sh` asegura que MySQL esté listo antes de iniciar Apache
- El frontend usa un build multi-stage para optimizar el tamaño de la imagen
- Todos los servicios están en la misma red Docker para facilitar la comunicación

---

## 📄 Licencia

Este proyecto es una práctica educativa.

---

**Última actualización:** Documentación creada para el proyecto de práctica Docker.

