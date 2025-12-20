#!/bin/bash
# Vecna ERP Development Server Starter

cd /home/julius/Vecna-ERP

echo "🚀 Starting Vecna ERP Development Server..."
echo ""
echo "📧 Login Credentials:"
echo "   Email: test@vecna.com"
echo "   Password: password"
echo ""
echo "🌐 Access URLs:"
echo "   App Panel:   http://127.0.0.1:8000/app/login"
echo "   Admin Panel: http://127.0.0.1:8000/admin/login"
echo ""
echo "Press Ctrl+C to stop the server"
echo "─────────────────────────────────────────────────"
echo ""

php artisan serve --host=127.0.0.1 --port=8000
