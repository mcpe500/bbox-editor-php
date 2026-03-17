<?php
$projectsDir = __DIR__ . "/projects";

if (!is_dir($projectsDir)) {
    mkdir($projectsDir, 0755, true);
}

function jsonResponse($data, int $statusCode = 200) {
    http_response_code($statusCode);
    header("Content-Type: application/json");
    echo json_encode($data);
    exit();
}

function getProjectImagePath(string $projectPath): ?string {
    $matches = glob($projectPath . "/image.*");
    if (!$matches) {
        return null;
    }

    foreach ($matches as $match) {
        if (is_file($match) && strtolower(basename($match)) !== "image.meta.json") {
            return $match;
        }
    }

    return null;
}

function getProjectImageMime(string $imagePath): string {
    $ext = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
    $mimeMap = [
        "png" => "image/png",
        "jpg" => "image/jpeg",
        "jpeg" => "image/jpeg",
        "gif" => "image/gif",
        "webp" => "image/webp"
    ];

    return $mimeMap[$ext] ?? "application/octet-stream";
}

if ($_SERVER["REQUEST_METHOD"] === "GET" && isset($_GET["action"])) {
    header("Content-Type: application/json");

    if ($_GET["action"] === "list") {
        $projects = [];
        if (is_dir($projectsDir)) {
            $dirs = scandir($projectsDir);
            foreach ($dirs as $dir) {
                if ($dir === '.' || $dir === '..') continue;
                $projectPath = $projectsDir . "/" . $dir;
                if (is_dir($projectPath)) {
                    $boxesFile = $projectPath . "/boxes.json";
                    $imageFile = getProjectImagePath($projectPath);
                    $resultFile = $projectPath . "/result.png";
                    $projects[] = [
                        "name" => $dir,
                        "hasImage" => $imageFile !== null && file_exists($imageFile),
                        "hasBoxes" => file_exists($boxesFile) && filesize($boxesFile) > 10,
                        "hasResult" => file_exists($resultFile)
                    ];
                }
            }
        }
        echo json_encode($projects);
        exit();
    }

    if ($_GET["action"] === "load" && isset($_GET["project"])) {
        $projectName = basename($_GET["project"]);
        $projectPath = $projectsDir . "/" . $projectName;
        
        if (!is_dir($projectPath)) {
            echo "[]";
            exit();
        }
        
        $boxesFile = $projectPath . "/boxes.json";
        if (file_exists($boxesFile)) {
            $rawBoxes = trim(file_get_contents($boxesFile));
            $decodedBoxes = json_decode($rawBoxes, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decodedBoxes)) {
                echo json_encode($decodedBoxes);
            } else {
                echo "[]";
            }
        } else {
            echo "[]";
        }
        exit();
    }

    if ($_GET["action"] === "getImage" && isset($_GET["project"])) {
        $projectName = basename($_GET["project"]);
        $projectPath = $projectsDir . "/" . $projectName;
        $imageFile = getProjectImagePath($projectPath);
        
        if ($imageFile && file_exists($imageFile)) {
            header("Content-Type: " . getProjectImageMime($imageFile));
            readfile($imageFile);
        }
        exit();
    }

    if ($_GET["action"] === "getResult" && isset($_GET["project"])) {
        $projectName = basename($_GET["project"]);
        $projectPath = $projectsDir . "/" . $projectName;
        $resultFile = $projectPath . "/result.png";
        
        if (file_exists($resultFile)) {
            header("Content-Type: image/png");
            readfile($resultFile);
        }
        exit();
    }

    if ($_GET["action"] === "export" && isset($_GET["project"])) {
        $projectName = basename($_GET["project"]);
        $projectPath = $projectsDir . "/" . $projectName;
        $boxesFile = $projectPath . "/boxes.json";
        $format = $_GET["format"] ?? "json";
        
        if (!file_exists($boxesFile)) {
            echo "No boxes to export";
            exit();
        }
        
        $boxes = json_decode(file_get_contents($boxesFile), true);
        if (!$boxes) $boxes = [];
        
        $filename = $projectName . "_boxes_" . date("Y-m-d_H-i-s");
        
        if ($format === "json") {
            header("Content-Type: application/json");
            header("Content-Disposition: attachment; filename=\"{$filename}.json\"");
            echo json_encode($boxes, JSON_PRETTY_PRINT);
            exit();
        }
        
        if ($format === "yolo") {
            header("Content-Type: text/plain");
            header("Content-Disposition: attachment; filename=\"{$filename}.txt\"");
            foreach ($boxes as $box) {
                $x_center = ($box["x0"] + $box["x1"]) / 2;
                $y_center = ($box["y0"] + $box["y1"]) / 2;
                $width = $box["x1"] - $box["x0"];
                $height = $box["y1"] - $box["y0"];
                echo sprintf("%d %.6f %.6f %.6f %.6f\n", 
                    $box["step"] - 1, 
                    $x_center, $y_center, $width, $height
                );
            }
            exit();
        }
        
        if ($format === "coco") {
            header("Content-Type: application/json");
            header("Content-Disposition: attachment; filename=\"{$filename}.json\"");
            
            $coco = [
                "images" => [],
                "annotations" => [],
                "categories" => [["id" => 1, "name" => "object", "supercategory" => "none"]]
            ];
            
            foreach ($boxes as $i => $box) {
                $coco["images"][] = ["id" => $i + 1, "file_name" => "image.jpg", "width" => 1, "height" => 1];
                $coco["annotations"][] = [
                    "id" => $i + 1,
                    "image_id" => $i + 1,
                    "category_id" => 1,
                    "bbox" => [$box["x0"], $box["y0"], $box["x1"] - $box["x0"], $box["y1"] - $box["y0"]],
                    "area" => ($box["x1"] - $box["x0"]) * ($box["y1"] - $box["y0"]),
                    "iscrowd" => 0
                ];
            }
            
            echo json_encode($coco, JSON_PRETTY_PRINT);
            exit();
        }
    }
    exit();
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "createProject") {
        $projectName = basename($_POST["name"] ?? "");
        if (empty($projectName)) {
            echo json_encode(["success" => false, "message" => "Project name required"]);
            exit();
        }
        
        $projectPath = $projectsDir . "/" . $projectName;
        if (is_dir($projectPath)) {
            echo json_encode(["success" => false, "message" => "Project already exists"]);
            exit();
        }
        
        mkdir($projectPath, 0755, true);
        file_put_contents($projectPath . "/boxes.json", "[]");
        
        echo json_encode(["success" => true, "project" => $projectName]);
        exit();
    }

    if ($action === "deleteProject") {
        $projectName = basename($_POST["name"] ?? "");
        $projectPath = $projectsDir . "/" . $projectName;
        
        if (is_dir($projectPath)) {
            array_map('unlink', glob("$projectPath/*"));
            rmdir($projectPath);
            echo json_encode(["success" => true]);
        } else {
            echo json_encode(["success" => false, "message" => "Project not found"]);
        }
        exit();
    }

    if ($action === "saveBoxes" && isset($_POST["project"])) {
        $projectName = basename($_POST["project"]);
        $projectPath = $projectsDir . "/" . $projectName;
        
        if (!is_dir($projectPath)) {
            echo json_encode(["success" => false, "message" => "Project not found"]);
            exit();
        }
        
        $raw = $_POST["boxes"] ?? file_get_contents("php://input");
        if (empty($raw)) {
            echo json_encode(["success" => false, "message" => "No data"]);
            exit();
        }
        
        $decodedBoxes = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decodedBoxes)) {
            echo json_encode(["success" => false, "message" => "Invalid boxes data"]);
            exit();
        }
        
        file_put_contents($projectPath . "/boxes.json", json_encode($decodedBoxes, JSON_PRETTY_PRINT));
        echo json_encode(["success" => true]);
        exit();
    }

    if ($action === "uploadImage" && isset($_POST["project"])) {
        try {
            $projectName = basename($_POST["project"]);
            $projectPath = $projectsDir . "/" . $projectName;
            
            if (!is_dir($projectPath)) {
                mkdir($projectPath, 0755, true);
            }
            
            if (!isset($_FILES["image"])) {
                jsonResponse(["success" => false, "message" => "No image uploaded"], 400);
            }
            
            $file = $_FILES["image"];
            if ($file["error"] !== UPLOAD_ERR_OK) {
                jsonResponse(["success" => false, "message" => "Upload error"], 400);
            }
            
            $allowed = ["image/png", "image/jpeg", "image/jpg", "image/gif", "image/webp"];
            if (!in_array($file["type"], $allowed, true)) {
                jsonResponse(["success" => false, "message" => "Invalid file type"], 400);
            }

            $extMap = [
                "image/png" => "png",
                "image/jpeg" => "jpg",
                "image/jpg" => "jpg",
                "image/gif" => "gif",
                "image/webp" => "webp"
            ];
            $extension = $extMap[$file["type"]] ?? null;
            if (!$extension) {
                jsonResponse(["success" => false, "message" => "Unsupported image type"], 400);
            }

            $existingImage = getProjectImagePath($projectPath);
            if ($existingImage && file_exists($existingImage)) {
                unlink($existingImage);
            }

            $targetPath = $projectPath . "/image." . $extension;
            if (!move_uploaded_file($file["tmp_name"], $targetPath)) {
                jsonResponse(["success" => false, "message" => "Failed to save uploaded image"], 500);
            }
            
            if (file_exists($projectPath . "/boxes.json")) {
                unlink($projectPath . "/boxes.json");
            }
            file_put_contents($projectPath . "/boxes.json", "[]");
            
            if (file_exists($projectPath . "/result.png")) {
                unlink($projectPath . "/result.png");
            }
            
            jsonResponse(["success" => true]);
        } catch (Throwable $e) {
            jsonResponse(["success" => false, "message" => "Image processing failed"], 500);
        }
    }

    echo json_encode(["success" => false, "message" => "Unknown action"]);
    exit();
}

if ($_SERVER["REQUEST_METHOD"] === "PUT") {
    $action = $_GET["action"] ?? "";
    
    if ($action === "generateResult" && isset($_GET["project"])) {
        try {
            $projectName = basename($_GET["project"]);
            $projectPath = $projectsDir . "/" . $projectName;
            
            $resultFile = $projectPath . "/result.png";
            $data = file_get_contents("php://input");
            $config = json_decode($data, true);
            if (!is_array($config)) {
                jsonResponse(["success" => false, "message" => "Invalid request body"], 400);
            }

            $imageData = $config["imageData"] ?? "";
            if (!is_string($imageData) || !preg_match('/^data:image\/png;base64,/', $imageData)) {
                jsonResponse(["success" => false, "message" => "Missing PNG image data"], 400);
            }

            $base64 = substr($imageData, strpos($imageData, ",") + 1);
            $binary = base64_decode($base64, true);
            if ($binary === false) {
                jsonResponse(["success" => false, "message" => "Invalid image data"], 400);
            }

            if (file_put_contents($resultFile, $binary) === false) {
                jsonResponse(["success" => false, "message" => "Failed to save result"], 500);
            }
            
            jsonResponse(["success" => true, "result" => "result.png"]);
        } catch (Throwable $e) {
            jsonResponse(["success" => false, "message" => "Result generation failed"], 500);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BBox Editor - Project Based</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        textarea::-webkit-scrollbar { width: 8px; }
        textarea::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 4px; }
        textarea::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        #canvas-container { cursor: crosshair; }
        .box-item.selected { background-color: #eff6ff; border-color: #3b82f6; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 font-sans min-h-screen flex flex-col">

    <header class="bg-white shadow-sm border-b border-slate-200 py-4 px-6 mb-6">
        <div class="max-w-7xl mx-auto flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">BBox Editor</h1>
                <p class="text-sm text-slate-500">Project-based bounding box management</p>
            </div>
            <div class="flex items-center gap-4">
                <button onclick="openNewProjectModal()" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors shadow-sm flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    New Project
                </button>
                <div class="relative">
                    <button id="btn-export" class="bg-purple-600 hover:bg-purple-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors shadow-sm flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                        </svg>
                        Export
                    </button>
                    <div id="export-menu" class="hidden absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg border border-slate-200 py-1 z-50">
                        <button onclick="exportFormat('json')" class="w-full text-left px-4 py-2 text-sm hover:bg-slate-50 flex items-center gap-2">
                            Download JSON
                        </button>
                        <button onclick="exportFormat('yolo')" class="w-full text-left px-4 py-2 text-sm hover:bg-slate-50 flex items-center gap-2">
                            YOLO Format
                        </button>
                        <button onclick="exportFormat('coco')" class="w-full text-left px-4 py-2 text-sm hover:bg-slate-50 flex items-center gap-2">
                            COCO Format
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <div class="max-w-7xl mx-auto w-full px-6 mb-6">
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
            <label class="block text-sm font-medium text-slate-600 mb-2">Select Project</label>
            <div class="flex gap-3">
                <select id="project-select" class="flex-1 border border-slate-300 rounded-lg px-3 py-2 text-sm" onchange="loadProject(this.value)">
                    <option value="">-- Select Project --</option>
                </select>
                <button onclick="deleteCurrentProject()" class="bg-red-50 text-red-600 border border-red-200 hover:bg-red-100 px-4 py-2 rounded-lg text-sm font-medium transition-colors">
                    Delete
                </button>
                <button onclick="generateResult()" class="bg-orange-500 hover:bg-orange-600 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    Generate Result
                </button>
            </div>
        </div>
    </div>

    <main class="max-w-7xl mx-auto w-full px-6 flex-1 flex flex-col lg:flex-row gap-6 mb-8">
        <div class="flex-1 flex flex-col gap-4">
            <div class="bg-white p-4 rounded-xl shadow-sm border border-slate-200 flex-1 flex flex-col items-center justify-center overflow-hidden min-h-[500px]">
                <div id="empty-state" class="text-center flex flex-col items-center justify-center text-slate-400">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-16 w-16 mb-4 opacity-50" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    <p class="text-lg font-medium">No Project Selected</p>
                    <p class="text-sm">Create or select a project to begin.</p>
                </div>
                <div id="no-image-state" class="text-center flex flex-col items-center justify-center text-slate-400 hidden">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-16 w-16 mb-4 opacity-50" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    <p class="text-lg font-medium">No Image</p>
                    <p class="text-sm">Upload an image to start drawing boxes.</p>
                    <label class="cursor-pointer bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors shadow-sm mt-4">
                        Upload Image
                        <input type="file" id="image-upload" accept="image/*" class="hidden">
                    </label>
                </div>
                <div id="canvas-container" class="relative hidden w-full h-full flex flex-col items-center justify-center overflow-auto gap-4">
                    <div class="w-full flex items-center justify-center overflow-auto">
                        <canvas id="editor-canvas" class="max-w-full h-auto border border-slate-300 shadow-sm"></canvas>
                    </div>
                    <div id="result-container" class="hidden w-full flex flex-col items-center">
                        <p class="text-sm font-medium text-slate-600 mb-2">Result Preview:</p>
                        <img id="result-image" class="max-w-full h-auto border border-slate-300 rounded-lg" />
                    </div>
                </div>
            </div>
            <div class="bg-blue-50 border border-blue-100 p-4 rounded-lg text-sm text-blue-800 flex gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 shrink-0" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
                </svg>
                <p><strong>How to use:</strong> Click and drag on the image to draw a bounding box. Click a box in the list to select. Double-click to edit.</p>
            </div>
        </div>

        <div class="w-full lg:w-96 flex flex-col gap-4">
            <div class="bg-white rounded-xl shadow-sm border border-slate-200 flex-1 flex flex-col overflow-hidden max-h-[400px]">
                <div class="bg-slate-50 border-b border-slate-200 px-4 py-3 flex justify-between items-center">
                    <h2 class="font-semibold text-slate-800">Box List</h2>
                    <span id="box-count" class="bg-slate-200 text-slate-600 text-xs font-bold px-2 py-1 rounded-full">0 boxes</span>
                </div>
                <div id="box-list" class="flex-1 overflow-y-auto p-2 space-y-2">
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-slate-200 flex-1 flex flex-col overflow-hidden">
                <div class="bg-slate-50 border-b border-slate-200 px-4 py-3 flex justify-between items-center">
                    <h2 class="font-semibold text-slate-800">Generated JSON</h2>
                </div>
                <div class="p-4 flex-1 flex flex-col">
                    <textarea id="json-output" class="w-full flex-1 bg-slate-800 text-green-400 font-mono text-sm p-4 rounded-lg border border-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none" readonly>
[
  // Draw boxes to generate JSON...
]
                    </textarea>
                </div>
                <div class="bg-slate-50 border-t border-slate-200 p-4 flex gap-3">
                    <button id="btn-save" class="flex-1 bg-green-600 hover:bg-green-700 text-white font-medium py-2 px-4 rounded-lg text-sm transition-colors flex justify-center items-center gap-2">
                        Save
                    </button>
                    <button id="btn-copy" class="flex-1 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-medium py-2 px-4 rounded-lg text-sm transition-colors flex justify-center items-center gap-2">
                        Copy
                    </button>
                    <button id="btn-clear" class="flex-1 bg-red-50 text-red-600 border border-red-200 hover:bg-red-100 font-medium py-2 px-4 rounded-lg text-sm transition-colors">
                        Clear
                    </button>
                </div>
            </div>
        </div>
    </main>

    <div id="new-project-modal" class="fixed inset-0 bg-black/50 hidden items-center justify-center z-50">
        <div class="bg-white rounded-xl shadow-xl p-6 w-full max-w-md mx-4">
            <h3 class="text-lg font-semibold mb-4">Create New Project</h3>
            <div class="mb-4">
                <label class="block text-sm font-medium text-slate-600 mb-1">Project Name</label>
                <input type="text" id="new-project-name" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" placeholder="e.g., dj_circuit_1">
            </div>
            <div class="flex gap-3">
                <button onclick="closeNewProjectModal()" class="flex-1 bg-slate-200 hover:bg-slate-300 text-slate-700 font-medium py-2 px-4 rounded-lg text-sm transition-colors">
                    Cancel
                </button>
                <button onclick="createProject()" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-lg text-sm transition-colors">
                    Create
                </button>
            </div>
        </div>
    </div>

    <div id="edit-modal" class="fixed inset-0 bg-black/50 hidden items-center justify-center z-50">
        <div class="bg-white rounded-xl shadow-xl p-6 w-full max-w-md mx-4">
            <h3 class="text-lg font-semibold mb-4">Edit Box #<span id="edit-step-display"></span></h3>
            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-sm font-medium text-slate-600 mb-1">Step</label>
                    <input type="number" id="edit-step" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" min="1">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-600 mb-1">Color</label>
                    <select id="edit-color" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                        <option value="red">Red</option>
                        <option value="blue">Blue</option>
                        <option value="green">Green</option>
                        <option value="darkorange">Orange</option>
                        <option value="purple">Purple</option>
                        <option value="brown">Brown</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-sm font-medium text-slate-600 mb-1">x0</label>
                    <input type="number" id="edit-x0" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" step="0.001" min="0" max="1">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-600 mb-1">y0</label>
                    <input type="number" id="edit-y0" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" step="0.001" min="0" max="1">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4 mb-6">
                <div>
                    <label class="block text-sm font-medium text-slate-600 mb-1">x1</label>
                    <input type="number" id="edit-x1" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" step="0.001" min="0" max="1">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-600 mb-1">y1</label>
                    <input type="number" id="edit-y1" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" step="0.001" min="0" max="1">
                </div>
            </div>
            <div class="flex gap-3">
                <button id="btn-delete-box" class="flex-1 bg-red-600 hover:bg-red-700 text-white font-medium py-2 px-4 rounded-lg text-sm transition-colors">
                    Delete
                </button>
                <button id="btn-cancel-edit" class="flex-1 bg-slate-200 hover:bg-slate-300 text-slate-700 font-medium py-2 px-4 rounded-lg text-sm transition-colors">
                    Cancel
                </button>
                <button id="btn-save-edit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-lg text-sm transition-colors">
                    Save
                </button>
            </div>
        </div>
    </div>

    <div id="toast" class="fixed bottom-4 right-4 bg-slate-800 text-white px-6 py-3 rounded-lg shadow-lg transform transition-transform translate-y-20 opacity-0 duration-300 font-medium text-sm">
        Saved to server!
    </div>

    <script>
        const canvas = document.getElementById('editor-canvas');
        const ctx = canvas.getContext('2d');
        const container = document.getElementById('canvas-container');
        const emptyState = document.getElementById('empty-state');
        const noImageState = document.getElementById('no-image-state');
        const jsonOutput = document.getElementById('json-output');
        const boxCountBadge = document.getElementById('box-count');
        const boxList = document.getElementById('box-list');
        const toast = document.getElementById('toast');
        const editModal = document.getElementById('edit-modal');

        let img = new Image();
        let boxes = [];
        let isDrawing = false;
        let startX, startY;
        let selectedBoxIndex = -1;
        let editingBoxIndex = -1;
        let currentProject = "";

        const colors = ["red", "blue", "green", "darkorange", "purple", "brown"];

        loadProjectList();

        function loadProjectList() {
            fetch('?action=list')
                .then(r => r.json())
                .then(data => {
                    const select = document.getElementById('project-select');
                    select.innerHTML = '<option value="">-- Select Project --</option>';
                    data.forEach(p => {
                        const opt = document.createElement('option');
                        opt.value = p.name;
                        let status = [];
                        if (p.hasImage) status.push('img');
                        if (p.hasBoxes) status.push('box');
                        if (p.hasResult) status.push('res');
                        opt.textContent = p.name + (status.length ? ` [${status.join(',')}]` : '');
                        select.appendChild(opt);
                    });
                });
        }

        function loadProject(name) {
            currentProject = name;
            boxes = [];
            selectedBoxIndex = -1;
            
            if (!name) {
                emptyState.classList.remove('hidden');
                noImageState.classList.add('hidden');
                container.classList.add('hidden');
                updateJSON();
                renderBoxList();
                return;
            }

            emptyState.classList.add('hidden');
            noImageState.classList.remove('hidden');
            container.classList.add('hidden');

            fetch(`?action=load&project=${encodeURIComponent(name)}`)
                .then(r => r.json())
                .then(data => {
                    boxes = data || [];
                    updateJSON();
                    renderBoxList();
                });

            fetch(`?action=getImage&project=${encodeURIComponent(name)}`)
                .then(r => r.blob())
                .then(blob => {
                    if (blob.size > 0) {
                        const url = URL.createObjectURL(blob);
                        img.onload = function() {
                            canvas.width = img.width;
                            canvas.height = img.height;
                            noImageState.classList.add('hidden');
                            container.classList.remove('hidden');
                            redraw();
                        }
                        img.src = url;
                    }
                })
                .catch(() => {
                    noImageState.classList.remove('hidden');
                    container.classList.add('hidden');
                });
        }

        function openNewProjectModal() {
            document.getElementById('new-project-modal').classList.remove('hidden');
            document.getElementById('new-project-modal').classList.add('flex');
        }

        function closeNewProjectModal() {
            document.getElementById('new-project-modal').classList.add('hidden');
            document.getElementById('new-project-modal').classList.remove('flex');
            document.getElementById('new-project-name').value = '';
        }

        function createProject() {
            const name = document.getElementById('new-project-name').value.trim();
            if (!name) {
                showToast('Please enter project name');
                return;
            }

            fetch('', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `action=createProject&name=${encodeURIComponent(name)}`
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    closeNewProjectModal();
                    loadProjectList();
                    document.getElementById('project-select').value = data.project;
                    loadProject(data.project);
                    showToast('Project created!');
                } else {
                    showToast(data.message);
                }
            });
        }

        function deleteCurrentProject() {
            if (!currentProject) return;
            if (!confirm(`Delete project "${currentProject}"?`)) return;

            fetch('', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `action=deleteProject&name=${encodeURIComponent(currentProject)}`
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    currentProject = '';
                    loadProjectList();
                    loadProject('');
                    showToast('Project deleted!');
                }
            });
        }

        document.getElementById('image-upload').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (!file || !currentProject) {
                if (!currentProject) showToast('Please select a project first');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'uploadImage');
            formData.append('project', currentProject);
            formData.append('image', file);

            fetch('', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        loadProject(currentProject);
                        showToast('Image uploaded!');
                    } else {
                        showToast(data.message);
                    }
                });
        });

        canvas.addEventListener('mousedown', function(e) {
            const rect = canvas.getBoundingClientRect();
            const scaleX = canvas.width / rect.width;
            const scaleY = canvas.height / rect.height;
            startX = (e.clientX - rect.left) * scaleX;
            startY = (e.clientY - rect.top) * scaleY;
            isDrawing = true;
        });

        canvas.addEventListener('mousemove', function(e) {
            if (!isDrawing) return;
            const rect = canvas.getBoundingClientRect();
            const scaleX = canvas.width / rect.width;
            const scaleY = canvas.height / rect.height;
            const currentX = (e.clientX - rect.left) * scaleX;
            const currentY = (e.clientY - rect.top) * scaleY;
            redraw();
            const color = colors[boxes.length % colors.length];
            ctx.strokeStyle = color;
            ctx.lineWidth = Math.max(2, canvas.width * 0.003);
            ctx.strokeRect(startX, startY, currentX - startX, currentY - startY);
            ctx.fillStyle = color;
            ctx.globalAlpha = 0.1;
            ctx.fillRect(startX, startY, currentX - startX, currentY - startY);
            ctx.globalAlpha = 1.0;
        });

        canvas.addEventListener('mouseup', function(e) {
            if (!isDrawing) return;
            isDrawing = false;
            const rect = canvas.getBoundingClientRect();
            const scaleX = canvas.width / rect.width;
            const scaleY = canvas.height / rect.height;
            const endX = (e.clientX - rect.left) * scaleX;
            const endY = (e.clientY - rect.top) * scaleY;
            if (Math.abs(endX - startX) < 5 || Math.abs(endY - startY) < 5) {
                redraw();
                return;
            }
            const x0 = Math.min(startX, endX) / canvas.width;
            const x1 = Math.max(startX, endX) / canvas.width;
            const y0 = Math.min(startY, endY) / canvas.height;
            const y1 = Math.max(startY, endY) / canvas.height;
            const color = colors[boxes.length % colors.length];
            boxes.push({
                step: boxes.length + 1,
                x0: parseFloat(x0.toFixed(3)),
                y0: parseFloat(y0.toFixed(3)),
                x1: parseFloat(x1.toFixed(3)),
                y1: parseFloat(y1.toFixed(3)),
                edgecolor: color,
                fontsize: 36
            });
            redraw();
            updateJSON();
            renderBoxList();
        });

        canvas.addEventListener('mouseleave', function() {
            if (isDrawing) { isDrawing = false; redraw(); }
        });

        function redraw() {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            if (img.src) { ctx.drawImage(img, 0, 0); }
            boxes.forEach((box, idx) => {
                const isSelected = idx === selectedBoxIndex;
                ctx.strokeStyle = box.edgecolor;
                ctx.lineWidth = Math.max(2, canvas.width * 0.003) * (isSelected ? 1.5 : 1);
                const x = box.x0 * canvas.width;
                const y = box.y0 * canvas.height;
                const w = (box.x1 - box.x0) * canvas.width;
                const h = (box.y1 - box.y0) * canvas.height;
                ctx.strokeRect(x, y, w, h);
                
                if (isSelected) {
                    ctx.setLineDash([5, 5]);
                    ctx.strokeStyle = '#3b82f6';
                    ctx.strokeRect(x - 2, y - 2, w + 4, h + 4);
                    ctx.setLineDash([]);
                }

                const badgeSize = Math.max(22, Math.min(Math.max(canvas.width, canvas.height) * 0.038, 42));
                const badgeX = Math.max(0, x - badgeSize * 0.72);
                const badgeY = Math.max(0, y - badgeSize * 0.82);

                ctx.fillStyle = box.edgecolor;
                ctx.fillRect(badgeX, badgeY, badgeSize, badgeSize);
                ctx.strokeStyle = 'rgba(255,255,255,0.95)';
                ctx.lineWidth = Math.max(1.5, badgeSize * 0.08);
                ctx.strokeRect(badgeX, badgeY, badgeSize, badgeSize);

                ctx.font = `bold ${Math.max(13, badgeSize * 0.56)}px Arial`;
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.lineJoin = 'round';
                ctx.strokeStyle = 'rgba(0,0,0,0.85)';
                ctx.lineWidth = Math.max(2, badgeSize * 0.14);
                ctx.strokeText(box.step.toString(), badgeX + badgeSize / 2, badgeY + badgeSize / 2);
                ctx.fillStyle = '#ffffff';
                ctx.fillText(box.step.toString(), badgeX + badgeSize / 2, badgeY + badgeSize / 2);
            });
        }

        function updateJSON() {
            boxCountBadge.textContent = `${boxes.length} box${boxes.length !== 1 ? 'es' : ''}`;
            if (boxes.length === 0) {
                jsonOutput.value = "[\n  // Draw boxes to generate JSON...\n]";
            } else {
                jsonOutput.value = JSON.stringify(boxes, null, 2);
            }
        }

        function renderBoxList() {
            boxList.innerHTML = '';
            boxes.forEach((box, idx) => {
                const item = document.createElement('div');
                item.className = `box-item p-3 rounded-lg border-2 border-slate-200 hover:bg-slate-50 cursor-pointer transition-all ${idx === selectedBoxIndex ? 'selected' : ''}`;
                item.dataset.index = idx;
                item.innerHTML = `
                    <div class="flex items-center justify-between mb-2">
                        <span class="font-semibold text-sm" style="color: ${box.edgecolor}">Step ${box.step}</span>
                        <span class="w-4 h-4 rounded-full" style="background-color: ${box.edgecolor}"></span>
                    </div>
                    <div class="text-xs text-slate-500 space-y-1">
                        <div class="grid grid-cols-2 gap-2">
                            <div>x0: <span class="font-mono">${box.x0.toFixed(3)}</span></div>
                            <div>y0: <span class="font-mono">${box.y0.toFixed(3)}</span></div>
                            <div>x1: <span class="font-mono">${box.x1.toFixed(3)}</span></div>
                            <div>y1: <span class="font-mono">${box.y1.toFixed(3)}</span></div>
                        </div>
                    </div>
                `;
                item.addEventListener('click', () => selectBox(idx));
                item.addEventListener('dblclick', () => openEditModal(idx));
                boxList.appendChild(item);
            });
        }

        function selectBox(idx) {
            selectedBoxIndex = idx;
            renderBoxList();
            redraw();
        }

        function openEditModal(idx) {
            editingBoxIndex = idx;
            const box = boxes[idx];
            document.getElementById('edit-step-display').textContent = box.step;
            document.getElementById('edit-step').value = box.step;
            document.getElementById('edit-color').value = box.edgecolor;
            document.getElementById('edit-x0').value = box.x0;
            document.getElementById('edit-y0').value = box.y0;
            document.getElementById('edit-x1').value = box.x1;
            document.getElementById('edit-y1').value = box.y1;
            editModal.classList.remove('hidden');
            editModal.classList.add('flex');
        }

        document.getElementById('btn-cancel-edit').addEventListener('click', function() {
            editModal.classList.add('hidden');
            editModal.classList.remove('flex');
            editingBoxIndex = -1;
        });

        document.getElementById('btn-save-edit').addEventListener('click', function() {
            if (editingBoxIndex === -1) return;
            
            const step = parseInt(document.getElementById('edit-step').value);
            const edgecolor = document.getElementById('edit-color').value;
            const x0 = parseFloat(document.getElementById('edit-x0').value);
            const y0 = parseFloat(document.getElementById('edit-y0').value);
            const x1 = parseFloat(document.getElementById('edit-x1').value);
            const y1 = parseFloat(document.getElementById('edit-y1').value);
            
            if (x0 >= x1 || y0 >= y1 || step < 1) {
                showToast('Invalid coordinates');
                return;
            }
            
            boxes[editingBoxIndex] = { step, x0, y0, x1, y1, edgecolor, fontsize: 36 };
            boxes.sort((a, b) => a.step - b.step);
            boxes.forEach((b, i) => b.step = i + 1);
            
            selectedBoxIndex = -1;
            editModal.classList.add('hidden');
            editModal.classList.remove('flex');
            editingBoxIndex = -1;
            
            updateJSON();
            renderBoxList();
            redraw();
            showToast('Box updated!');
        });

        document.getElementById('btn-delete-box').addEventListener('click', function() {
            if (editingBoxIndex === -1) return;
            
            boxes.splice(editingBoxIndex, 1);
            boxes.forEach((b, i) => b.step = i + 1);
            
            selectedBoxIndex = -1;
            editModal.classList.add('hidden');
            editModal.classList.remove('flex');
            editingBoxIndex = -1;
            
            updateJSON();
            renderBoxList();
            redraw();
            showToast('Box deleted!');
        });

        document.getElementById('btn-clear').addEventListener('click', function() {
            boxes = [];
            selectedBoxIndex = -1;
            updateJSON();
            renderBoxList();
            redraw();
        });

        document.getElementById('btn-copy').addEventListener('click', function() {
            if (boxes.length === 0) return;
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(jsonOutput.value).then(() => showToast('Copied to clipboard!'));
            }
        });

        document.getElementById('btn-save').addEventListener('click', function() {
            if (!currentProject) {
                showToast('Please select a project first');
                return;
            }
            if (boxes.length === 0) {
                showToast('No boxes to save');
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'saveBoxes');
            formData.append('project', currentProject);
            formData.append('boxes', JSON.stringify(boxes));

            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    showToast('Saved!');
                } else {
                    showToast(data.message || 'Save failed');
                }
            })
            .catch(() => showToast('Save failed'));
        });

        document.getElementById('btn-export').addEventListener('click', function(e) {
            e.stopPropagation();
            document.getElementById('export-menu').classList.toggle('hidden');
        });

        document.addEventListener('click', function() {
            document.getElementById('export-menu').classList.add('hidden');
        });

        function exportFormat(format) {
            if (!currentProject) {
                showToast('Please select a project first');
                return;
            }
            if (boxes.length === 0) {
                showToast('No boxes to export');
                return;
            }
            window.location.href = `?action=export&project=${encodeURIComponent(currentProject)}&format=${format}`;
        }

        function generateResult() {
            if (!currentProject) {
                showToast('Please select a project first');
                return;
            }
            if (boxes.length === 0) {
                showToast('No boxes to generate result');
                return;
            }

            const resultCanvas = document.createElement('canvas');
            resultCanvas.width = canvas.width;
            resultCanvas.height = canvas.height;
            const resultCtx = resultCanvas.getContext('2d');
            if (!resultCtx) {
                showToast('Canvas export is not supported in this browser');
                return;
            }

            if (img.complete && img.naturalWidth > 0) {
                resultCtx.drawImage(img, 0, 0, resultCanvas.width, resultCanvas.height);
            } else {
                resultCtx.fillStyle = '#ffffff';
                resultCtx.fillRect(0, 0, resultCanvas.width, resultCanvas.height);
            }

            boxes.forEach((box) => {
                const x = box.x0 * resultCanvas.width;
                const y = box.y0 * resultCanvas.height;
                const w = (box.x1 - box.x0) * resultCanvas.width;
                const h = (box.y1 - box.y0) * resultCanvas.height;
                const badgeSize = Math.max(22, Math.min(Math.max(resultCanvas.width, resultCanvas.height) * 0.038, 42));
                const badgeX = Math.max(0, x - badgeSize * 0.72);
                const badgeY = Math.max(0, y - badgeSize * 0.82);

                resultCtx.strokeStyle = box.edgecolor || 'red';
                resultCtx.lineWidth = Math.max(3, resultCanvas.width * 0.004);
                resultCtx.strokeRect(x, y, w, h);

                resultCtx.fillStyle = box.edgecolor || 'red';
                resultCtx.fillRect(badgeX, badgeY, badgeSize, badgeSize);
                resultCtx.strokeStyle = 'rgba(255,255,255,0.95)';
                resultCtx.lineWidth = Math.max(1.5, badgeSize * 0.08);
                resultCtx.strokeRect(badgeX, badgeY, badgeSize, badgeSize);

                resultCtx.font = `bold ${Math.max(13, badgeSize * 0.56)}px Arial`;
                resultCtx.textAlign = 'center';
                resultCtx.textBaseline = 'middle';
                resultCtx.lineJoin = 'round';
                resultCtx.strokeStyle = 'rgba(0,0,0,0.85)';
                resultCtx.lineWidth = Math.max(2, badgeSize * 0.14);
                resultCtx.strokeText(String(box.step), badgeX + badgeSize / 2, badgeY + badgeSize / 2);
                resultCtx.fillStyle = '#ffffff';
                resultCtx.fillText(String(box.step), badgeX + badgeSize / 2, badgeY + badgeSize / 2);
            });

            const imageData = resultCanvas.toDataURL('image/png');

            fetch(`?action=generateResult&project=${encodeURIComponent(currentProject)}`, {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ imageData })
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    const resultImg = document.getElementById('result-image');
                    resultImg.src = `?action=getResult&project=${encodeURIComponent(currentProject)}&t=${Date.now()}`;
                    document.getElementById('result-container').classList.remove('hidden');
                    showToast('Result generated!');
                    loadProjectList();
                } else {
                    showToast(data.message);
                }
            });
        }

        function showToast(msg) {
            toast.textContent = msg;
            toast.style.transform = 'translateY(0)';
            toast.style.opacity = '1';
            setTimeout(() => {
                toast.style.transform = 'translateY(20px)';
                toast.style.opacity = '0';
            }, 2000);
        }
    </script>
</body>
</html>
