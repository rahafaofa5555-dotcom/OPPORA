<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadCvRequest;
use App\Models\Application;
use App\Models\Cv;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
 * CV management (FR-03 CV part, NFR-02).
 *
 * Files are stored on the private "local" disk (storage/app/private/cvs),
 * never in public/, under a random name. They can only be read through
 * these routes:
 *   - the student who owns the CV, and
 *   - a company the student has applied to (through that application).
 */
class CvController extends Controller
{
    private const DISK = 'local';

    /** Upload a CV, or replace the one the student already has. */
    public function store(UploadCvRequest $request): JsonResponse
    {
        $student = $this->student($request);
        $file = $request->file('cv');

        $newPath = $file->store('cvs', self::DISK); // random file name
        $oldPath = $student->cv?->file_path;

        try {
            $cv = DB::transaction(fn () => Cv::updateOrCreate(
                ['student_id' => $student->id],
                [
                    'file_name' => self::cleanName($file->getClientOriginalName()),
                    'file_path' => $newPath,
                    'file_size_kb' => max(1, (int) ceil($file->getSize() / 1024)),
                    'uploaded_at' => now(),
                ],
            ));
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete($newPath);
            throw $e;
        }

        if ($oldPath && $oldPath !== $newPath) {
            Storage::disk(self::DISK)->delete($oldPath);
        }

        return response()->json(['data' => self::summary($cv)], $oldPath ? 200 : 201);
    }

    /** The signed-in student opens their own CV. */
    public function show(Request $request): StreamedResponse
    {
        $cv = $this->student($request)->cv;
        abort_unless($cv, 404, 'You have not uploaded a CV yet.');

        return $this->stream($cv);
    }

    /** A company opens the CV of a student who applied to one of its opportunities. */
    public function showForApplication(Request $request, Application $application): StreamedResponse
    {
        $company = $request->user('web')->company()->firstOrFail();
        abort_unless($application->opportunity?->company_id === $company->id, 403);

        $cv = $application->student?->cv;
        abort_unless($cv, 404, 'This student has not uploaded a CV.');

        return $this->stream($cv);
    }

    private function stream(Cv $cv): StreamedResponse
    {
        abort_unless(Storage::disk(self::DISK)->exists($cv->file_path), 404, 'The CV file is missing.');

        // "inline" opens the PDF in the browser tab; it can still be saved from there.
        return Storage::disk(self::DISK)->response($cv->file_path, $cv->file_name, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }

    private function student(Request $request): Student
    {
        return $request->user('web')->student()->with('cv')->firstOrFail();
    }

    /** Keep only a safe display name, for example "Sara CV.pdf". */
    private static function cleanName(string $name): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);
        $base = trim(preg_replace('/[^\pL\pN _.()-]+/u', '', $base) ?? '');
        $base = mb_substr($base === '' ? 'CV' : $base, 0, 200);

        return $base.'.pdf';
    }

    /** @return array{file_name: string, file_size_kb: int, uploaded_at: ?string} */
    public static function summary(Cv $cv): array
    {
        return [
            'file_name' => $cv->file_name,
            'file_size_kb' => $cv->file_size_kb,
            'uploaded_at' => $cv->uploaded_at?->toIso8601String(),
        ];
    }
}
