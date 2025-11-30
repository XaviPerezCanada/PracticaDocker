# Documentación Técnica - Proceso de Creación de Dockerfiles y Docker Compose

Este documento explica en detalle el proceso de creación de los Dockerfiles, la configuración de docker-compose.yml y la resolución del conflicto de puertos.

---

## 📦 1. Creación del Dockerfile del Backend

### Objetivo
Crear una imagen Docker que ejecute PHP 8.2 con Apache y todas las extensiones necesarias para conectarse a MySQL.

### Proceso Paso a Paso

#### Paso 1: Seleccionar la imagen base

```dockerfile
FROM php:8.2-apache
```

**Decisión técnica:**
- Elegimos `php:8.2-apache` porque:
  - Ya incluye Apache configurado
  - PHP 8.2 es una versión moderna y estable
  - Evita tener que instalar y configurar Apache manualmente

**Alternativas consideradas:**
- `php:8.2-fpm` + Nginx (más complejo, requiere configuración adicional)
- `php:8.2-cli` + Apache manual (más trabajo de configuración)

#### Paso 2: Instalar extensiones PHP para MySQL

```dockerfile
RUN docker-php-ext-install mysqli pdo pdo_mysql
```

**Explicación:**
- `docker-php-ext-install` es una herramienta incluida en las imágenes oficiales de PHP
- Instala las extensiones directamente desde el código fuente
- `mysqli`: Extensión mejorada de MySQL
- `pdo`: Abstracción de base de datos (permite cambiar de DB fácilmente)
- `pdo_mysql`: Driver PDO específico para MySQL

**Orden de instalación:**
- Primero PDO, luego el driver específico (dependencia)

#### Paso 3: Instalar herramientas del sistema

```dockerfile
RUN apt-get update && apt-get install -y bash netcat-openbsd && rm -rf /var/lib/apt/lists/*
```

**Desglose:**
- `apt-get update`: Actualiza la lista de paquetes disponibles
- `bash`: Necesario para ejecutar scripts bash (como wait-for-it.sh)
- `netcat-openbsd`: Herramienta de red necesaria para wait-for-it.sh
  - Permite verificar si un puerto está abierto
  - Alternativa: `netcat-traditional`, pero openbsd es más común
- `rm -rf /var/lib/apt/lists/*`: **IMPORTANTE** - Limpia la caché de apt
  - Reduce el tamaño de la imagen final
  - Mejora la seguridad (menos archivos = menos superficie de ataque)

**Optimización:**
- Todo en un solo RUN para crear una sola capa en Docker
- Reduce el número de capas = imagen más eficiente

#### Paso 4: Configurar wait-for-it.sh

```dockerfile
COPY wait-for-it.sh /usr/bin/wait-for-it
RUN chmod +x /usr/bin/wait-for-it
```

**Propósito:**
- `wait-for-it.sh` es un script que espera a que un servicio (MySQL) esté listo
- Previene errores de conexión cuando el backend inicia antes que MySQL
- Ubicado en `/usr/bin/` para que esté en el PATH del sistema

**Por qué es necesario:**
- Docker Compose no garantiza el orden exacto de inicio
- Aunque usemos `depends_on`, solo espera que el contenedor inicie, no que el servicio esté listo
- MySQL puede tardar varios segundos en estar listo para conexiones

#### Paso 5: Copiar el código de la aplicación

```dockerfile
COPY . /var/www/html/
```

**Consideraciones:**
- Copia todos los archivos del directorio `backend/` a `/var/www/html/`
- Este es el directorio por defecto de Apache en imágenes PHP oficiales
- **Nota:** En producción, sería mejor copiar archivos específicos y excluir otros

**Mejora futura posible:**
```dockerfile
COPY *.php /var/www/html/
COPY config.php /var/www/html/
# Evitar copiar archivos innecesarios
```

#### Paso 6: Exponer el puerto

```dockerfile
EXPOSE 80
```

**Documentación:**
- `EXPOSE` es principalmente documentación
- Indica que la aplicación usa el puerto 80
- El mapeo real se hace en `docker-compose.yml`

---

## 📦 2. Creación del Dockerfile del Frontend

### Objetivo
Crear una imagen optimizada para ejecutar una aplicación Vue.js con el menor tamaño posible.

### Decisión: Multi-Stage Build

Elegimos un build multi-stage porque:
1. **Reducción de tamaño:** Alpine Linux es mucho más pequeño que la imagen completa de Node
2. **Seguridad:** Menos paquetes = menos vulnerabilidades
3. **Rapidez:** Instalación de dependencias en imagen completa, ejecución en Alpine

### Proceso Paso a Paso

#### Stage 1: Instalación de Dependencias

```dockerfile
FROM node:18 AS deps
WORKDIR /app
COPY package*.json ./
RUN npm install
```

**Estrategia:**
1. Usamos la imagen completa de Node (`node:18`) porque:
   - Tiene todas las herramientas necesarias para compilar dependencias nativas
   - Algunos paquetes npm requieren herramientas de compilación

2. Copiamos solo `package*.json`:
   - Docker cachea las capas
   - Si el código cambia pero las dependencias no, no reinstala
   - **Optimización clave**

3. Instalamos dependencias:
   - Esto puede tomar tiempo y espacio
   - Se hace en la imagen completa que tiene todas las herramientas

**Resultado del Stage 1:**
- Imagen con Node completo + todas las dependencias instaladas
- Lista para copiar solo los `node_modules` al siguiente stage

#### Stage 2: Imagen Final Optimizada

```dockerfile
FROM node:18-alpine
WORKDIR /app
COPY --from=deps /app/node_modules ./node_modules
COPY . .
EXPOSE 8080
CMD ["npm", "run", "serve"]
```

**Estrategia:**

1. **Imagen Alpine:**
   - `node:18-alpine` es una imagen basada en Alpine Linux
   - Tamaño: ~40MB vs ~900MB de la imagen completa
   - Incluye solo lo esencial

2. **Copia selectiva:**
   - `COPY --from=deps`: Copia desde el stage anterior
   - Solo copia `node_modules` ya instalados
   - No necesita instalar de nuevo (sin herramientas de compilación)

3. **Copia del código:**
   - Copia todo el código fuente
   - En este stage ya no se instalan dependencias

4. **Comando de ejecución:**
   - `CMD ["npm", "run", "serve"]`: Ejecuta el servidor de desarrollo
   - En producción, usaría `npm run build` y serviría archivos estáticos

**Comparación de tamaños:**

| Enfoque | Tamaño Aproximado |
|---------|-------------------|
| Sin multi-stage (node:18) | ~900MB |
| Multi-stage (Alpine final) | ~200MB |
| **Ahorro** | **~700MB** |

---

## 🐙 3. Configuración de Docker Compose

### Estructura General

```yaml
version: '3.8'

services:
  # Servicios individuales

volumes:
  # Volúmenes persistentes

networks:
  # Redes personalizadas
```

### Decisiones de Diseño

#### 1. Red Personalizada

```yaml
networks:
  app-network:
    driver: bridge
```

**Por qué:**
- Aislamiento: Los servicios solo se comunican entre ellos
- DNS interno: Pueden resolverse por nombre (ej: `mysql_contenidor`)
- Seguridad: No expuestos a la red host innecesariamente

**Comunicación entre servicios:**
- Backend → MySQL: `mysql_contenidor:3306`
- phpMyAdmin → MySQL: `mysql_contenidor:3306`
- Frontend → Backend: `backend_contenidor:80` (si es necesario)

#### 2. Volúmenes Persistentes

```yaml
volumes:
  mysql_data:
```

**Propósito:**
- Los datos de MySQL se guardan en un volumen
- Persisten aunque el contenedor se elimine
- Permite backups y restauración

**Ubicación del volumen:**
- En Linux: `/var/lib/docker/volumes/`
- En Windows: Gestión interna de Docker Desktop

#### 3. Dependencias entre Servicios

```yaml
depends_on:
  - mysql
```

**Comportamiento:**
- Docker Compose inicia MySQL primero
- Espera a que el contenedor esté "creado" (no "listo")
- **Limitación:** No espera a que MySQL acepte conexiones

**Solución:**
- Usamos `wait-for-it.sh` en el backend
- Espera activamente a que MySQL esté listo

#### 4. Variables de Entorno

```yaml
environment:
  DB_HOST: mysql_contenidor
  DB_USER: root
  DB_PASS: root
  DB_NAME: elementos
```

**Ventajas:**
- Separación de configuración y código
- Fácil cambio sin modificar código
- Diferentes configuraciones para dev/prod

**Uso en PHP:**
```php
$host = getenv('DB_HOST') ?: 'localhost';
```
- Si la variable existe (Docker), la usa
- Si no (XAMPP/local), usa el valor por defecto

---

## 🔌 4. Resolución del Conflicto de Puertos

### Problema Identificado

El usuario tenía los siguientes servicios corriendo en Docker:
- `mongo-exp`: puerto 8081
- `rabbitmq`: puerto 15672
- `postgres`: puerto 5432
- `mongo`: puerto 27017

Y nuestro proyecto intentaba usar:
- Backend: puerto 8000 ✅ (sin conflicto)
- Frontend: puerto 8080 ✅ (sin conflicto)
- phpMyAdmin: puerto 8081 ❌ **CONFLICTO**

### Proceso de Resolución

#### Paso 1: Identificación del Conflicto

```
Puerto 8081:
  - Servicio existente: mongo-exp (8081:8081)
  - Servicio nuevo: phpMyAdmin (8081:80)
  → CONFLICTO: Dos servicios intentando usar el mismo puerto
```

#### Paso 2: Análisis de Puertos Disponibles

| Puerto | Estado | Uso |
|--------|--------|-----|
| 8000 | ✅ Libre | Backend |
| 8080 | ✅ Libre | Frontend |
| 8081 | ❌ Ocupado | mongo-exp |
| 8082 | ✅ Libre | **Nueva elección para phpMyAdmin** |
| 8083+ | ✅ Libres | Disponibles |

#### Paso 3: Cambio en docker-compose.yml

**Antes:**
```yaml
phpmyadmin:
  ports:
    - "8081:80"  # Conflicto con mongo-exp
```

**Después:**
```yaml
phpmyadmin:
  ports:
    - "8082:80"  # Sin conflictos
```

#### Paso 4: Verificación

Después del cambio, los puertos quedan así:

| Servicio | Puerto Host | Estado |
|----------|-------------|--------|
| Backend | 8000 | ✅ Sin conflicto |
| Frontend | 8080 | ✅ Sin conflicto |
| phpMyAdmin | 8082 | ✅ Sin conflicto |
| mongo-exp | 8081 | ✅ Sin conflicto |

### Consideraciones para Futuros Puertos

**Puertos comunes y su uso:**
- 3306: MySQL (evitar exponer si no es necesario)
- 5432: PostgreSQL
- 27017: MongoDB
- 8080: Aplicaciones web comunes
- 8081-8090: Aplicaciones adicionales

**Recomendación:**
- Documentar todos los puertos usados
- Mantener un registro de asignaciones
- Verificar antes de asignar nuevos puertos

### Cómo Verificar Puertos en Uso

**Windows (PowerShell):**
```powershell
# Ver puerto específico
netstat -ano | findstr :8081

# Ver todos los puertos
netstat -ano
```

**Linux/Mac:**
```bash
# Ver puerto específico
lsof -i :8081

# Ver todos los puertos escuchando
netstat -tulpn | grep LISTEN
```

**Docker:**
```bash
# Ver puertos mapeados de contenedores
docker ps --format "table {{.Names}}\t{{.Ports}}"

# Ver puertos específicos
docker port nombre_contenedor
```

---

## 🔄 5. Flujo de Ejecución Completo

### Secuencia de Inicio

1. **Docker Compose inicia los servicios:**

```
docker-compose up -d
```

2. **MySQL inicia primero** (por `depends_on`):
   - Crea el volumen `mysql_data` si no existe
   - Ejecuta el script `init.sql`
   - Inicia el servidor MySQL
   - Espera conexiones en el puerto 3306

3. **Backend intenta iniciar:**
   - Construye la imagen si es necesario
   - Ejecuta `wait-for-it.sh mysql_contenidor:3306`
   - Espera hasta 30 segundos
   - Cuando MySQL está listo, inicia Apache
   - Expone el puerto 8000

4. **Frontend inicia después del backend:**
   - Construye la imagen si es necesario
   - Ejecuta `npm run serve`
   - Expone el puerto 8080

5. **phpMyAdmin inicia después de MySQL:**
   - Descarga la imagen si es necesario
   - Se conecta a MySQL usando las variables de entorno
   - Expone el puerto 8082

### Diagrama de Dependencias

```
MySQL (puerto interno 3306)
  ├── Backend (depende de MySQL, puerto 8000)
  │     └── Frontend (depende de Backend, puerto 8080)
  └── phpMyAdmin (depende de MySQL, puerto 8082)
```

### Comunicación entre Servicios

```
Frontend (8080) 
  └─HTTP─→ Backend (8000)
             └─PDO─→ MySQL (3306 interno)

phpMyAdmin (8082)
  └─MySQL Protocol─→ MySQL (3306 interno)
```

---

## 🎯 Resumen de Mejores Prácticas Aplicadas

### Dockerfile

1. ✅ Usar imágenes oficiales
2. ✅ Minimizar el número de capas (combinar RUN)
3. ✅ Limpiar caché (apt, npm, etc.)
4. ✅ Usar multi-stage builds cuando sea apropiado
5. ✅ Exponer solo los puertos necesarios
6. ✅ Usar .dockerignore para excluir archivos innecesarios

### Docker Compose

1. ✅ Usar redes personalizadas
2. ✅ Usar volúmenes para datos persistentes
3. ✅ Definir dependencias claras
4. ✅ Usar variables de entorno para configuración
5. ✅ Documentar puertos y servicios
6. ✅ Verificar conflictos de puertos antes de desplegar

### Seguridad

1. ✅ No exponer más puertos de los necesarios
2. ✅ Usar variables de entorno en lugar de credenciales hardcodeadas
3. ✅ Limpiar herramientas innecesarias en imágenes finales
4. ✅ Usar imágenes Alpine cuando sea posible

---

## 📚 Recursos Adicionales

- [Documentación oficial de Docker](https://docs.docker.com/)
- [Documentación de Docker Compose](https://docs.docker.com/compose/)
- [Best practices para Dockerfiles](https://docs.docker.com/develop/develop-images/dockerfile_best-practices/)
- [Multi-stage builds](https://docs.docker.com/build/building/multi-stage/)
- [wait-for-it script](https://github.com/vishnubob/wait-for-it)

---

**Documento creado como parte de la práctica de Docker.**

