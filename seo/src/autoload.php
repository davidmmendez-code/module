<?php
spl_autoload_register(function (string $class) {
    if (str_starts_with($class, 'Seo\\')) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
