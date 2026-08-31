<?php

namespace App\Core;

class View
{
    public static function render(string $viewPath, array $data = [], ?string $layout = 'admin_layout')
    {
        extract($data); // Extract data into variables for the view

        // Start output buffering
        ob_start();

        // Include the actual view file
        $viewFile = __DIR__ . "/../Views/{$viewPath}.php";
        if (!file_exists($viewFile)) {
            throw new \Exception("View file not found: {$viewFile}");
        }
        include $viewFile;

        $content = ob_get_clean(); // Get the buffered content

        // Include the layout if specified
        if ($layout) {
            $layoutFile = __DIR__ . "/../Views/layouts/{$layout}.php";
            if (!file_exists($layoutFile)) {
                throw new \Exception("Layout file not found: {$layoutFile}");
            }
            // Pass content to layout
            $contentToLayout = $content;
            include $layoutFile;
        } else {
            echo $content; // If no layout, just echo the content
        }
    }

    public static function renderComponent(string $componentPath, array $data = [])
    {
        extract($data);
        $componentFile = __DIR__ . "/../Views/components/{$componentPath}.php";
        if (!file_exists($componentFile)) {
            throw new \Exception("Component file not found: {$componentFile}");
        }
        include $componentFile;
    }
}
