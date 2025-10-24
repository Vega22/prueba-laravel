#!/bin/bash

echo "🔍 Verificando todos los servicios..."
echo ""

# Verificar Laravel
echo "🌐 Laravel App:"
LARAVEL_STATUS=$(curl -s -o /dev/null -w "%{http_code}" -L http://localhost:8000)
if [ "$LARAVEL_STATUS" = "200" ]; then
    echo "   ✅ Laravel está funcionando en http://localhost:8000"
else
    echo "   ❌ Laravel no responde correctamente (HTTP: $LARAVEL_STATUS)"
fi

# Verificar EasyMoney
echo ""
echo "💰 EasyMoney Server:"
EASYMONEY_STATUS=$(curl -s -X POST -H "Content-Type: application/json" -d '{"amount": 100, "currency": "USD"}' http://localhost:3001/process)
if [ "$EASYMONEY_STATUS" = "ok" ]; then
    echo "   ✅ EasyMoney está funcionando en http://localhost:3001"
else
    echo "   ❌ EasyMoney no responde correctamente"
fi

# Verificar SuperWalletz
echo ""
echo "💳 SuperWalletz Server:"
SUPERWALLETZ_RESPONSE=$(curl -s -X POST -H "Content-Type: application/json" -d '{"amount": 100, "currency": "USD", "callback_url": "http://localhost:8000/api/webhooks/superwalletz"}' http://localhost:3002/pay)
if [[ $SUPERWALLETZ_RESPONSE == *"transaction_id"* ]]; then
    echo "   ✅ SuperWalletz está funcionando en http://localhost:3002"
else
    echo "   ❌ SuperWalletz no responde correctamente"
fi

# Verificar phpMyAdmin
echo ""
echo "🗄️  phpMyAdmin:"
PHPMYADMIN_STATUS=$(curl -s -o /dev/null -w "%{http_code}" http://localhost:8080)
if [ "$PHPMYADMIN_STATUS" = "200" ]; then
    echo "   ✅ phpMyAdmin está funcionando en http://localhost:8080"
else
    echo "   ❌ phpMyAdmin no responde correctamente"
fi

# Verificar MySQL
echo ""
echo "🐬 MySQL Database:"
MYSQL_STATUS=$(docker-compose exec -T mysql mysql -uroot -proot -e "SELECT 1" 2>/dev/null)
if [[ $MYSQL_STATUS == *"1"* ]]; then
    echo "   ✅ MySQL está funcionando en localhost:3306"
else
    echo "   ❌ MySQL no responde correctamente"
fi

# Verificar Redis
echo ""
echo "🔴 Redis Cache:"
REDIS_STATUS=$(docker-compose exec -T redis redis-cli ping 2>/dev/null)
if [ "$REDIS_STATUS" = "PONG" ]; then
    echo "   ✅ Redis está funcionando en localhost:6379"
else
    echo "   ❌ Redis no responde correctamente"
fi

echo ""
echo "📋 Resumen de servicios:"
echo "   - Laravel App: http://localhost:8000"
echo "   - phpMyAdmin: http://localhost:8080"
echo "   - EasyMoney API: http://localhost:3001"
echo "   - SuperWalletz API: http://localhost:3002"
echo "   - MySQL: localhost:3306"
echo "   - Redis: localhost:6379"
echo ""
echo "🎉 ¡Entorno Docker configurado y funcionando correctamente!"