#!/bin/bash

echo "🚀 Iniciando entorno Docker para Laravel Payments..."

# Construir e iniciar contenedores
docker-compose up -d --build

echo "⏳ Esperando que los servicios estén listos..."
sleep 15

# Ejecutar migraciones
echo "📊 Ejecutando migraciones..."
docker-compose exec laravel php artisan migrate --force

# Generar key de aplicación
echo "🔑 Generando application key..."
docker-compose exec laravel php artisan key:generate --force

# Limpiar cache
echo "🧹 Limpiando cache..."
docker-compose exec laravel php artisan config:clear
docker-compose exec laravel php artisan cache:clear

echo "✅ Entorno Docker configurado correctamente!"
echo ""
echo "🌐 Servicios disponibles:"
echo "   - Laravel App: http://localhost:8000"
echo "   - phpMyAdmin: http://localhost:8080"
echo "   - MySQL: localhost:3306"
echo "   - Redis: localhost:6379"
echo "   - EasyMoney Server: localhost:3001"
echo "   - SuperWalletz Server: localhost:3002"
echo ""
echo "📋 Para ver logs: docker-compose logs -f"
echo "🛑 Para detener: docker-compose down"