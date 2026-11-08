# Apache virtual host (local development)

Add this to XAMPP's `httpd-vhosts.conf`, replacing the path with your own clone
location (use forward slashes), then restart Apache.

```apache
Listen 8088
<VirtualHost *:8088>
    ServerName localhost
    DocumentRoot "C:/Users/YOURNAME/dev/codelingo/backend/public"
    <Directory "C:/Users/YOURNAME/dev/codelingo/backend/public">
        Require all granted
        AllowOverride None
        FallbackResource /index.php
    </Directory>
</VirtualHost>
```