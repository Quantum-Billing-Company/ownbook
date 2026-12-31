<?php

namespace App\Http\Controllers;

use App\Support\VideoUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** The composer sends a video here in pieces, before the post itself (see VideoUpload). */
class VideoUploadController extends Controller
{
    /** Start an upload, or find the one to go on with ("resume" is the id from last time). */
    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'size' => 'required|integer|min:1',
            'resume' => 'nullable|string|max:40',
        ]);

        $upload = VideoUpload::find($data['resume'] ?? null);
        if (! $upload || $upload->size !== (int) $data['size']) {
            try {
                $upload = VideoUpload::start($data['name'], (int) $data['size']);
            } catch (InvalidArgumentException $e) {
                return response()->json(['error' => $e->getMessage()], 422);
            }
        }

        return $this->state($upload);
    }

    public function show(string $id): JsonResponse
    {
        return $this->state($this->find($id));
    }

    public function append(Request $request, string $id): JsonResponse
    {
        $upload = $this->find($id);
        $offset = filter_var($request->input('offset'), FILTER_VALIDATE_INT);
        $piece = $request->file('piece');

        // A piece that did not arrive whole: the browser sends it again from the same place.
        if ($offset === false || ! $piece || ! $piece->isValid()) {
            return $this->state($upload, 409);
        }

        try {
            $added = $upload->append($piece->getRealPath(), $offset);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return $this->state($upload, $added ? 200 : 409);
    }

    public function destroy(string $id): JsonResponse
    {
        VideoUpload::find($id)?->delete();

        return response()->json(['ok' => true]);
    }

    protected function find(string $id): VideoUpload
    {
        return VideoUpload::find($id) ?? abort(response()->json(['error' => __('The video upload was not found. Choose the video again.')], 404));
    }

    protected function state(VideoUpload $upload, int $status = 200): JsonResponse
    {
        return response()->json([
            'id' => $upload->id,
            'name' => $upload->name,
            'size' => $upload->size,
            'offset' => $upload->offset(),
            'piece' => VideoUpload::pieceSize(),
        ], $status);
    }
}
