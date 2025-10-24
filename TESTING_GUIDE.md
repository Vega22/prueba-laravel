# 🧪 Guía Completa para Probar la API de Pagos

## � **Inicio Rápido (5 minutos)**

### 1. Levantar servicios con Docker:

```bash
docker-compose up -d
```

### 2. Crear usuario y obtener token:

```bash
docker exec laravel_app php artisan tinker --execute="
\$user = \App\Models\User::factory()->create([
    'name' => 'Test User API',
    'email' => 'test-api@example.com',
    'status' => \App\Enum\UserStatus::ACTIVE
]);
\$token = \$user->createToken('api-test')->plainTextToken;
echo '🔑 Token: ' . \$token . PHP_EOL;
echo '🆔 User ID: ' . \$user->id . PHP_EOL;
"
```

### 3. Probar pago inmediato:

```bash
# Reemplaza TOKEN y USER_ID con los valores de arriba
curl -X POST "http://localhost:8000/api/payments" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer TOKEN" \
  -d '{"user_id":USER_ID,"amount":25,"currency":"USD","gateway":"easy_money"}'
```

### 4. ✅ Si ves `"success":true` ¡ya tienes todo funcionando!

---

## �📋 **Tabla de Contenidos Completa**

1. [Configuración Inicial](#configuración-inicial)
2. [Verificar que Todo Está Funcionando](#verificar-que-todo-está-funcionando)
3. [Crear Usuario y Token](#crear-usuario-y-token)
4. [Probar Flujo EasyMoney (Síncrono)](#probar-flujo-easymoney-síncrono)
5. [Probar Flujo SuperWalletz (Asíncrono)](#probar-flujo-superwalletz-asíncrono)
6. [Probar Webhooks](#probar-webhooks)
7. [Probar Funcionalidades Adicionales](#probar-funcionalidades-adicionales)
8. [Probar Seguridad](#probar-seguridad)

---

## 🔧 **1. Configuración Inicial**

### ⚠️ **ESTE PROYECTO USA DOCKER - Sigue estos pasos exactos**

### Paso 1: Verificar Docker

```bash
# Asegúrate de tener Docker instalado y corriendo
docker --version
docker-compose --version
```

### Paso 2: Levantar todos los servicios con Docker

```bash
# Desde la raíz del proyecto
docker-compose up -d

# Verificar que todos los contenedores estén corriendo
docker ps
```

**Debes ver estos contenedores:**

-   `laravel_app` (Puerto 8000)
-   `easymoney_server` (Puerto 3001→3000)
-   `superwalletz_server` (Puerto 3002→3003)
-   `mysql_db` (Puerto 3306)
-   `redis_cache` (Puerto 6379)
-   `phpmyadmin` (Puerto 8080)

### Paso 3: Verificar que la API funciona

```bash
curl -X GET "http://localhost:8000/api/health" -H "Accept: application/json"
```

**Respuesta esperada:**

```json
{
    "status": "ok",
    "timestamp": "2025-10-24T21:02:08Z",
    "service": "Payment Integration API"
}
```

### ⚠️ **Si no tienes Docker (No Recomendado):**

```bash
# Solo si no puedes usar Docker
cp .env.example .env
php artisan key:generate
composer install
php artisan migrate:fresh --seed

# Servidores mock en terminales separadas
cd PAY-SERVERS && npm install
node easy-money.js &    # Puerto 3000
node super-walletz.js & # Puerto 3003
php artisan serve --port=8000
```

---

## 🚀 **2. Verificar que Todo Está Funcionando**

### ✅ **Con Docker (Recomendado):**

Los servidores ya están corriendo con `docker-compose up -d`. Solo verifica:

```bash
# Verificar API Laravel
curl "http://localhost:8000/api/health"

# Verificar EasyMoney Gateway
curl -X POST "http://localhost:3001/process" \
  -H "Content-Type: application/json" \
  -d '{"amount": 2500}'
# Debe responder: ok

# Verificar SuperWalletz Gateway
curl -X POST "http://localhost:3002/pay" \
  -H "Content-Type: application/json" \
  -d '{"amount": 75.50, "currency": "USD"}'
# Debe responder: {"transaction_id":"trx_12345"}
```

### ⚠️ **Sin Docker (Solo si no tienes Docker):**

### Terminal 1: Servidor EasyMoney

```bash
cd PAY-SERVERS
node easy-money.js
# Debería mostrar: "Servidor de pago EasyMoney ejecutándose en el puerto 3000"
```

### Terminal 2: Servidor SuperWalletz

```bash
cd PAY-SERVERS
node super-walletz.js
# Debería mostrar: "Servidor de pago SuperWalletz ejecutándose en el puerto 3003"
```

### Terminal 3: Laravel API

```bash
php artisan serve --port=8000
# API disponible en: http://localhost:8000
```

---

## 👤 **3. Crear Usuario y Token (OBLIGATORIO)**

### ⚠️ **IMPORTANTE:** El sistema usa Docker, así que debes usar el contenedor de Laravel

### Paso 1: Verificar que los contenedores estén corriendo

```bash
docker ps
# Debes ver: laravel_app, easymoney_server, superwalletz_server
```

### Paso 2: Crear usuario usando Docker (Método Recomendado)

```bash
# Ejecutar desde la raíz del proyecto
docker exec laravel_app php artisan tinker --execute="
\$user = \App\Models\User::factory()->create([
    'name' => 'Test User API',
    'email' => 'test-api@example.com',
    'status' => \App\Enum\UserStatus::ACTIVE
]);

\$token = \$user->createToken('api-test')->plainTextToken;
echo '🆔 User ID: ' . \$user->id . PHP_EOL;
echo '📧 Email: ' . \$user->email . PHP_EOL;
echo '🔑 Token: ' . \$token . PHP_EOL;
echo '✅ Status: ' . \$user->status->value . PHP_EOL;
echo '🔗 UUID: ' . \$user->uuid . PHP_EOL;
echo PHP_EOL . '📋 Copia este token para usar en Postman o curl' . PHP_EOL;
"
```

### Ejemplo de salida esperada:

```
🆔 User ID: 10
📧 Email: test-api@example.com
🔑 Token: 2|zBsScz5XL9PdxBeeCwOBdPjlqREWu0yhVq60X4QLdf76e7c2
✅ Status: active
🔗 UUID: b17ec5eb-46a5-3c1b-9e5b-7ec7544b1caf

📋 Copia este token para usar en Postman o curl
```

### Paso 3: Guardar la información

**⚠️ IMPORTANTE:** Guarda esta información para los siguientes pasos:

-   **Token:** `2|zBsScz5XL9PdxBeeCwOBdPjlqREWu0yhVq60X4QLdf76e7c2`
-   **User ID:** `10`
-   **Email:** `test-api@example.com`

### Método Alternativo: Si no tienes Docker

```bash
# Solo si NO usas Docker
php artisan tinker --execute="
\$user = \App\Models\User::factory()->create([
    'name' => 'Test User API',
    'email' => 'test-api@example.com',
    'status' => \App\Enum\UserStatus::ACTIVE
]);
\$token = \$user->createToken('api-test')->plainTextToken;
echo 'Token: ' . \$token . PHP_EOL;
echo 'User ID: ' . \$user->id . PHP_EOL;
"
```

---

## 💳 **4. Probar Flujo EasyMoney (Síncrono)**

### 4.1 Verificar Gateways Disponibles

```bash
curl -X GET "http://localhost:8000/api/payments/gateways" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE"
```

**Respuesta esperada:**

```json
{
    "success": true,
    "data": [
        {
            "name": "easy_money",
            "label": "EasyMoney",
            "display_name": "Easy Money",
            "is_synchronous": true,
            "supports_webhooks": false,
            "supported_currencies": ["USD", "EUR"],
            "accepts_only_integers": true
        }
    ]
}
```

### 4.2 Crear Pago EasyMoney Exitoso

**⚠️ REEMPLAZA con tu token y user ID del paso 3:**

```bash
curl -X POST "http://localhost:8000/api/payments" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer 2|zBsScz5XL9PdxBeeCwOBdPjlqREWu0yhVq60X4QLdf76e7c2" \
  -d '{
    "user_id": 10,
    "amount": 25.00,
    "currency": "USD",
    "gateway": "easy_money"
  }'
```

**✅ Respuesta exitosa esperada:**

```json
{
    "success": true,
    "message": "ok",
    "data": {
        "transaction_id": "bb629481-1176-4ea9-93f2-70a06eca03af",
        "external_transaction_id": null,
        "status": "success",
        "gateway": "easy_money",
        "response_time": 5
    }
}
```

### 4.3 Crear Pago EasyMoney con Decimales (Error)

```bash
curl -X POST "http://localhost:8000/api/payments" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -d '{
    "user_id": 1,
    "amount": 25.123,
    "currency": "USD",
    "gateway": "easy_money"
  }'
```

**Respuesta esperada (400):**

```json
{
    "success": false,
    "message": "Payment failed",
    "data": {
        "status": "failed",
        "message": "EasyMoney gateway error"
    }
}
```

---

## 🔄 **5. Probar Flujo SuperWalletz (Asíncrono)**

### 5.1 Crear Pago SuperWalletz

**⚠️ REEMPLAZA con tu token y user ID del paso 3:**

```bash
curl -X POST "http://localhost:8000/api/payments" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer 2|zBsScz5XL9PdxBeeCwOBdPjlqREWu0yhVq60X4QLdf76e7c2" \
  -d '{
    "user_id": 10,
    "amount": 195.25,
    "currency": "USD",
    "gateway": "super_walletz"
  }'
```

**✅ Respuesta exitosa esperada:**

```json
{
    "success": true,
    "message": "Payment initiated successfully",
    "data": {
        "transaction_id": "0af30ebd-4972-428e-92ab-3164f7fb0562",
        "external_transaction_id": "trx_90218",
        "status": "processing",
        "gateway": "super_walletz",
        "response_time": 6
    }
}
```

### 5.2 Verificar Estado del Pago

```bash
curl -X GET "http://localhost:8000/api/payments/018c2e4d-7b2a-4f1c-8e3b-9d5f7a8c9e0c" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE"
```

---

## 🎣 **6. Probar Webhooks**

### 6.1 Webhook SuperWalletz Manual

```bash
# Generar signature (usar herramienta online o script)
# Payload: {"external_id":"018c2e4d-7b2a-4f1c-8e3b-9d5f7a8c9e0c","payment_id":"sw_12345","status":"success"}
# Secret: "super-walletz-secret-key"

curl -X POST "http://localhost:8000/api/webhooks/super-walletz" \
  -H "Content-Type: application/json" \
  -H "X-Signature: GENERATED_SIGNATURE_HERE" \
  -d '{
    "external_id": "018c2e4d-7b2a-4f1c-8e3b-9d5f7a8c9e0c",
    "payment_id": "sw_12345",
    "status": "success",
    "message": "Payment completed successfully"
  }'
```

### 6.2 Script para Generar Signature

```php
// En tinker: php artisan tinker
$payload = json_encode([
    'external_id' => '018c2e4d-7b2a-4f1c-8e3b-9d5f7a8c9e0c',
    'payment_id' => 'sw_12345',
    'status' => 'success'
]);

$secret = 'super-walletz-secret-key';
$signature = hash_hmac('sha256', $payload, $secret);
echo "Signature: " . $signature;
```

---

## 📊 **7. Probar Funcionalidades Adicionales**

### 7.1 Historial de Transacciones

```bash
curl -X GET "http://localhost:8000/api/users/1/transactions" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE"
```

### 7.2 Estadísticas de Pagos

```bash
curl -X GET "http://localhost:8000/api/payments/stats" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE"
```

### 7.3 Reintentar Pago Fallido

```bash
curl -X POST "http://localhost:8000/api/payments/TRANSACTION_ID/retry" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE"
```

---

## 🔒 **8. Probar Seguridad**

### 8.1 Probar Rate Limiting

```bash
# Ejecutar múltiples veces rápidamente
for i in {1..10}; do
  curl -X POST "http://localhost:8000/api/payments" \
    -H "Content-Type: application/json" \
    -H "Authorization: Bearer YOUR_TOKEN_HERE" \
    -d '{"user_id":1,"amount":10,"gateway":"easy_money"}' &
done
wait
```

### 8.2 Probar Autorización Incorrecta

```bash
# Intentar crear pago para otro usuario
curl -X POST "http://localhost:8000/api/payments" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -d '{
    "user_id": 999,
    "amount": 25,
    "gateway": "easy_money"
  }'
```

**Respuesta esperada (403):**

```json
{
    "message": "This action is unauthorized."
}
```

### 8.3 Probar Webhook Sin Signature

```bash
curl -X POST "http://localhost:8000/api/webhooks/super-walletz" \
  -H "Content-Type: application/json" \
  -d '{
    "external_id": "test-id",
    "status": "success"
  }'
```

**Respuesta esperada (401):**

```json
{
    "message": "Webhook signature required"
}
```

---

## 🎯 **9. Health Check**

```bash
curl -X GET "http://localhost:8000/api/health" \
  -H "Accept: application/json"
```

**Respuesta esperada:**

```json
{
    "status": "ok",
    "timestamp": "2025-10-24T10:30:00Z",
    "service": "Payment Integration API"
}
```

---

## 🐛 **10. Troubleshooting**

### ❌ **Problemas Comunes y Soluciones:**

#### 1. **"User with ID X is not active"**

```bash
# SOLUCIÓN: Crear usuario con enum correcto
docker exec laravel_app php artisan tinker --execute="
\$user = \App\Models\User::factory()->create([
    'status' => \App\Enum\UserStatus::ACTIVE
]);
echo 'Usuario creado con ID: ' . \$user->id;
"
```

#### 2. **"Too many payment attempts"**

```bash
# SOLUCIÓN: Limpiar cache de rate limiting
docker exec laravel_app php artisan cache:clear
```

#### 3. **"Could not resolve host: easy-money"**

```bash
# SOLUCIÓN: Verificar que los contenedores estén en la misma red
docker network ls
docker network inspect prueba-laravel_laravel_network
```

#### 4. **"Connection refused localhost:3001"**

```bash
# PROBLEMA: URLs mal configuradas
# SOLUCIÓN: Verificar .env tenga URLs internas de Docker:
# EASY_MONEY_URL=http://easymoney:3000
# SUPER_WALLETZ_URL=http://superwalletz:3003
```

#### 5. **"Column not found: 1054 Unknown column 'url'"**

```bash
# SOLUCIÓN: Ejecutar migraciones
docker exec laravel_app php artisan migrate:fresh
```

#### 6. **"Return value must be of type array, null returned"**

```bash
# PROBLEMA: Gateway devuelve texto, no JSON
# SOLUCIÓN: Ya está corregida en AbstractPaymentGateway.php
# Solo asegúrate de tener la versión más reciente
```

#### 7. **Error 401 "Unauthenticated"**

-   ✅ Verificar que el token sea correcto y completo
-   ✅ Verificar que el header sea: `Authorization: Bearer TOKEN`
-   ✅ Verificar que el usuario esté activo

#### 8. **Error 403 "This action is unauthorized"**

-   ✅ Verificar que `user_id` en el payload coincida con el dueño del token
-   ✅ No puedes crear pagos para otros usuarios

### 🔍 **Comandos de Diagnóstico:**

```bash
# Verificar estado de contenedores
docker ps

# Verificar logs de Laravel
docker exec laravel_app tail -20 storage/logs/laravel.log

# Verificar conectividad entre contenedores
docker exec laravel_app ping easymoney
docker exec laravel_app ping superwalletz

# Verificar configuración de gateways
docker exec laravel_app php artisan tinker --execute="
echo 'EasyMoney URL: ' . config('payments.gateways.easy_money.url') . PHP_EOL;
echo 'SuperWalletz URL: ' . config('payments.gateways.super_walletz.url') . PHP_EOL;
"

# Reiniciar todos los servicios si hay problemas
docker-compose restart
```

### 🆘 **Si Nada Funciona:**

```bash
# Reinicio completo
docker-compose down
docker-compose up -d --build

# Esperar 10 segundos y verificar
sleep 10
curl "http://localhost:8000/api/health"
```

---

## 📝 **Script de Testing Automático**

```bash
#!/bin/bash
# test-api.sh

# ⚠️ IMPORTANTE: Reemplaza estos valores con los tuyos del paso 3
API_URL="http://localhost:8000"
TOKEN="2|zBsScz5XL9PdxBeeCwOBdPjlqREWu0yhVq60X4QLdf76e7c2"
USER_ID=10

echo "🧪 Testing Payment API..."

# Test 1: Health Check
echo "1. Testing Health Check..."
curl -s "$API_URL/api/health" | jq .

# Test 2: Get Gateways
echo "2. Testing Get Gateways..."
curl -s -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" "$API_URL/api/payments/gateways" | jq .

# Test 3: Create EasyMoney Payment
echo "3. Testing EasyMoney Payment..."
RESPONSE=$(curl -s -X POST "$API_URL/api/payments" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d "{\"user_id\":$USER_ID,\"amount\":25,\"currency\":\"USD\",\"gateway\":\"easy_money\"}")

echo $RESPONSE | jq .

# Extract transaction ID for further tests
TRANSACTION_ID=$(echo $RESPONSE | jq -r '.data.transaction_id')

# Test 4: Create SuperWalletz Payment
echo "4. Testing SuperWalletz Payment..."
curl -s -X POST "$API_URL/api/payments" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d "{\"user_id\":$USER_ID,\"amount\":75.50,\"currency\":\"USD\",\"gateway\":\"super_walletz\"}" | jq .

# Test 5: Get User Transactions
echo "5. Testing Get User Transactions..."
curl -s -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" "$API_URL/api/users/$USER_ID/transactions" | jq .

echo "✅ Testing completed!"
echo "💡 Tip: Si quieres probar rate limiting, ejecuta este script varias veces seguidas"
```

### 🎯 **Crear y Ejecutar el Script:**

```bash
# Crear el archivo
cat > test-api.sh << 'EOF'
#!/bin/bash
# ⚠️ REEMPLAZA TOKEN y USER_ID con tus valores
API_URL="http://localhost:8000"
TOKEN="TU_TOKEN_AQUI"
USER_ID=TU_USER_ID_AQUI

echo "🧪 Testing Payment API..."
curl -s "$API_URL/api/health" | jq .
curl -s -H "Authorization: Bearer $TOKEN" "$API_URL/api/payments/gateways" | jq .
curl -s -X POST "$API_URL/api/payments" -H "Content-Type: application/json" -H "Authorization: Bearer $TOKEN" -d "{\"user_id\":$USER_ID,\"amount\":25,\"currency\":\"USD\",\"gateway\":\"easy_money\"}" | jq .
echo "✅ Testing completed!"
EOF

# Dar permisos de ejecución
chmod +x test-api.sh

# Ejecutar
./test-api.sh
```

---

## ✅ **Checklist Final de Verificación**

Antes de reportar problemas, verifica que has completado estos pasos:

### **Configuración Base:**

-   [ ] ✅ Docker y Docker Compose instalados
-   [ ] ✅ `docker-compose up -d` ejecutado exitosamente
-   [ ] ✅ Contenedores corriendo: `docker ps` muestra 6 contenedores
-   [ ] ✅ Health check responde: `curl http://localhost:8000/api/health`

### **Usuario y Token:**

-   [ ] ✅ Usuario creado con `\App\Enum\UserStatus::ACTIVE`
-   [ ] ✅ Token generado y guardado
-   [ ] ✅ User ID anotado
-   [ ] ✅ Token tiene formato: `ID|HASH` (ej: `2|abc123...`)

### **Tests Básicos:**

-   [ ] ✅ EasyMoney: Pago síncrono exitoso `"status":"success"`
-   [ ] ✅ SuperWalletz: Pago asíncrono iniciado `"status":"processing"`
-   [ ] ✅ Gateways: Lista disponible con 2 gateways
-   [ ] ✅ Rate Limiting: Bloqueado después de múltiples requests

### **Datos de Ejemplo Funcionales:**

```bash
# Usuario de ejemplo que funciona:
Token: 2|zBsScz5XL9PdxBeeCwOBdPjlqREWu0yhVq60X4QLdf76e7c2
User ID: 10
Email: fresh-postman@example.com

# Test rápido:
curl -X POST "http://localhost:8000/api/payments" \
  -H "Authorization: Bearer 2|zBsScz5XL9PdxBeeCwOBdPjlqREWu0yhVq60X4QLdf76e7c2" \
  -H "Content-Type: application/json" \
  -d '{"user_id":10,"amount":25,"currency":"USD","gateway":"easy_money"}'
```

### **🎯 Para Postman:**

-   [ ] ✅ Importar: `docs/postman-collection.json`
-   [ ] ✅ Configurar variable `api_token` con tu token
-   [ ] ✅ Configurar variable `user_id` con tu user ID
-   [ ] ✅ Ejecutar colección completa

---

## 🎉 **¡Listo para Producción!**

Con esta guía tienes todo lo necesario para:

-   ✅ **Probar manualmente** con curl
-   ✅ **Automatizar** con Postman
-   ✅ **Depurar problemas** con troubleshooting
-   ✅ **Validar seguridad** con tests específicos

**💡 La API está completamente funcional y lista para ser integrada.**

¡Con esta guía completa puedes probar todos los aspectos de la API! 🚀
