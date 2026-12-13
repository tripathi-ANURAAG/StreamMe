<?php

namespace Core;

class Router
{
    private $routes = [/*  0 GET=> [0=>[path,handler], 1=>[path,handler]],   1 POST=> [0=>[path,handler], 1=>[path,handler]]*/];
    
    public function get(string $path, string $handler):void
    {
        $this->routes['GET'][/*kai saaare get ops honge*/] = ['path'=>$path, 'handler'=>$handler];
    }



    public function post(string $path, string $handler):void
    {
        $this->routes['POST'][/*kai saaare post ops honge*/] = ['path'=>$path, 'handler'=>$handler];
    }



    public function run()
    {
        $method= $_SERVER['REQUEST_METHOD'];

        //Request not part of GET or POST
        if(!isset($this->routes[$method])){
            http_response_code(405);
            echo "method not allowed";
            exit;
        }

        
        echo '<pre>';
        print_r($this->routes);

        //Request is OK, but no matching route founded
        http_response_code(404);
        echo "Page not found";
        exit;    
    }

}