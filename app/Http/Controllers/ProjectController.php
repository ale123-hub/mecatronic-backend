<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log; 

class ProjectController extends Controller
{
    // Variables de conexión directa a tu Cloudinary
    private $cloudinary_url = "https://api.cloudinary.com/v1_1/dgdzygi4j/image/upload";
    private $preset = "ml_default"; 

    // 1. LISTAR PROYECTOS
    public function index()
    {
        try {
            return response()->json(Project::with(['semester', 'shift', 'students', 'teachers'])->get());
        } catch (\Throwable $e) {
            Log::error('Error en Index: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    // 2. GUARDAR PROYECTO
    public function store(Request $request)
    {
        $data = $request->validate([
            'title'       => 'required|string|max:255',
            'description' => 'nullable|string',
            'category'    => 'nullable|string|max:100',
            'semester_id' => 'required|exists:semesters,id',
            'shift_id'    => 'required|exists:shifts,id',
            'image'       => 'nullable|image|mimes:jpeg,png,jpg,webp|max:10240', 
        ]);

        // Si el Frontend envía el archivo de imagen único
        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            $file = $request->file('image');
            
            // Enviamos el binario directamente a la API de Cloudinary
            $response = Http::attach(
                'file', 
                file_get_contents($file->getRealPath()), 
                $file->getClientOriginalName()
            )->post($this->cloudinary_url, [
                'upload_preset' => $this->preset,
            ]);

            if ($response->successful()) {
                // Reemplazamos el archivo por la URL permanente de internet
                $data['image'] = $response->json()['secure_url'];
            } else {
                Log::error('Error En Cloudinary (Store): ' . $response->body());
                return response()->json(['error' => 'No se pudo subir la imagen a la nube'], 400);
            }
        }

        $project = Project::create($data);

        // Sincronizar relaciones intactas (Alumnos y Profesores)
        $this->syncRelations($project, $request);

        return response()->json($project->load(['semester', 'shift', 'students', 'teachers']), 201);
    }

    // 3. MOSTRAR UN PROYECTO
    public function show(Project $project)
    {
        return response()->json($project->load(['semester', 'shift', 'students', 'teachers']));
    }

    // 4. ACTUALIZAR PROYECTO
    public function update(Request $request, Project $project)
    {
        $data = $request->validate([
            'title'       => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'category'    => 'nullable|string|max:100',
            'semester_id' => 'sometimes|required|exists:semesters,id',
            'shift_id'    => 'sometimes|required|exists:shifts,id',
            'image'       => 'nullable|image|mimes:jpeg,png,jpg,webp|max:10240',
        ]);

        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            $file = $request->file('image');

            $response = Http::attach(
                'file', 
                file_get_contents($file->getRealPath()), 
                $file->getClientOriginalName()
            )->post($this->cloudinary_url, [
                'upload_preset' => $this->preset,
            ]);

            if ($response->successful()) {
                $data['image'] = $response->json()['secure_url'];
            } else {
                Log::error('Error En Cloudinary (Update): ' . $response->body());
                return response()->json(['error' => 'No se pudo actualizar la imagen en la nube'], 400);
            }
        } else {
            // Si el usuario no edita la foto, evitamos que se altere la URL actual
            unset($data['image']);
        }

        $project->update($data);
        
        $this->syncRelations($project, $request);

        return response()->json([
            'message' => 'Proyecto actualizado',
            'project' => $project->load(['semester', 'shift', 'students', 'teachers'])
        ]);
    }

    // 5. ELIMINAR PROYECTO
    public function destroy(Project $project)
    {
        // Ya no eliminamos localmente, el registro se borra directo de la BD
        $project->delete();
        return response()->json(['message' => 'Proyecto eliminado'], 200);
    }

    // TU LÓGICA DE RELACIONES TOTALMENTE INTACTA Y FUNCIONAL
    private function syncRelations($project, $request)
    {
        // --- PROCESAR ESTUDIANTES ---
        if ($request->has('student_ids')) {
            $inputStudents = json_decode($request->student_ids, true);
            $studentIds = [];

            if (is_array($inputStudents)) {
                foreach ($inputStudents as $item) {
                    if (is_numeric($item)) {
                        $studentIds[] = $item;
                    } elseif (!empty($item)) {
                        $newStudent = Student::firstOrCreate(['name' => $item]);
                        $studentIds[] = $newStudent->id;
                    }
                }
                $project->students()->sync($studentIds);
            }
        }

        // --- PROCESAR PROFESORES ---
        if ($request->has('teacher_ids')) {
            $inputTeachers = json_decode($request->teacher_ids, true);
            $teacherIds = [];

            if (is_array($inputTeachers)) {
                foreach ($inputTeachers as $item) {
                    if (is_numeric($item)) {
                        $teacherIds[] = $item;
                    } elseif (!empty($item)) {
                        $newTeacher = Teacher::firstOrCreate(['name' => $item]);
                        $teacherIds[] = $newTeacher->id;
                    }
                }
                $project->teachers()->sync($teacherIds);
            }
        }
    }
}