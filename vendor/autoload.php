<?php
spl_autoload_register(function(string $class): void {
    $prefix='App\\';
    if(str_starts_with($class,$prefix)){
        $file=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
        if(is_file($file)) require $file;
    }
});
