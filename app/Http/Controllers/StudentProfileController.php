<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateStudentProfileRequest;
use App\Http\Resources\StudentProfileResource;
use App\Models\Interest;
use App\Models\Skill;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentProfileController extends Controller
{
    public function show(Request $request): StudentProfileResource
    {
        return new StudentProfileResource($this->profile($request));
    }

    public function update(UpdateStudentProfileRequest $request): StudentProfileResource
    {
        $student = $this->profile($request);
        $data = $request->validated();

        DB::transaction(function () use ($student, $data): void {
            $student->user->update(['full_name' => $data['full_name']]);
            $student->update([
                'university' => $data['university'] ?? null,
                'major' => $data['major'] ?? null,
            ]);
            $student->skills()->sync(self::idsFor(Skill::class, $data['skills'] ?? []));
            $student->interests()->sync(self::idsFor(Interest::class, $data['interests'] ?? []));
        });

        return new StudentProfileResource($student->fresh());
    }

    private function profile(Request $request): Student
    {
        return $request->user('web')->student()
            ->with(['user', 'skills', 'interests', 'cv'])
            ->firstOrFail();
    }

    /**
     * Find each name (ignoring upper/lower case) or create it, and return the IDs.
     *
     * @param  class-string<Model>  $model
     * @param  list<string>  $names
     * @return list<int>
     */
    private static function idsFor(string $model, array $names): array
    {
        return array_map(function (string $name) use ($model): int {
            $existing = $model::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();

            return ($existing ?? $model::create(['name' => $name]))->getKey();
        }, $names);
    }
}
