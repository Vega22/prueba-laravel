FROM node:18-alpine

# Instalar dependencias
WORKDIR /app
COPY package*.json ./
RUN npm install

# Copiar código
COPY . .

# Exponer puertos
EXPOSE 3001 3002

# El comando se especifica en docker-compose.yml