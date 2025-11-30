# --- Stage 1: Instalación de dependencias ---

FROM node:18 AS deps

WORKDIR /app

COPY package*.json ./

RUN npm install

# --- Stage 2: Ejecución (Alpine) ---

FROM node:18-alpine

WORKDIR /app

COPY --from=deps /app/node_modules ./node_modules

COPY . .

EXPOSE 8080

CMD ["npm", "run", "serve"]