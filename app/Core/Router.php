<?php

namespace App\Core;

class Router
{
    private array $routes = [];

    public function addRoute(string $method, string $uri, string $action)
    {
        // Store parameters in a regular expression
        $pattern = preg_replace('/\{([a-zA-Z0-9_]+)\}/', '(?P<$1>[a-zA-Z0-9_-]+)', $uri);
        $this->routes[] = [
            'method' => $method,
            'uri' => $uri,
            'pattern' => "#^" . $pattern . "$#",
            'action' => $action
        ];
    }

    public function dispatch()
    {
        $method = $_SERVER['REQUEST_METHOD'];
        $uri = strtok($_SERVER['REQUEST_URI'], '?'); // Remove query string

        foreach ($this->routes as $route) {
            if ($route['method'] === $method && preg_match($route['pattern'], $uri, $matches)) {
                // Extract named parameters from matches
                $params = [];
                foreach ($matches as $key => $value) {
                    if (is_string($key)) {
                        $params[$key] = $value;
                    }
                }
                $this->executeAction($route['action'], $params);
                return;
            }
        }

        // No route found
        http_response_code(404);
        echo "404 Not Found";
        exit();
    }

    private function executeAction(string $action, array $params = [])
    {
        list($controllerName, $methodName) = explode('@', $action);
        $controllerClass = "App\\Controllers\\" . $controllerName;

        if (!class_exists($controllerClass)) {
            throw new \Exception("Controller {$controllerClass} not found.");
        }

        $controller = new $controllerClass();

        if (!method_exists($controller, $methodName)) {
            throw new \Exception("Method {$methodName} not found in controller {$controllerClass}.");
        }

        // Call the controller method with any parameters
        call_user_func_array([$controller, $methodName], array_values($params));
    }
}
