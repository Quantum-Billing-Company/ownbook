<?php

namespace App\Http\Controllers;

use App\Support\Embed;
use App\Support\LinkPreview;
use App\Support\PostWriter;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Throwable;

/**
 * The owner's web composer: status updates, rich articles, pictures (several, or pasted),
 * a video (sent before the post by VideoUploadController), audio files and recordings, documents, shared links and pasted Facebook posts.
 */
class ComposerController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'mode' => 'nullable|in:status,article',
            'title' => 'nullable|string|max:200',
            'body' => 'nullable|string|max:100000',
            'html' => 'nullable|string|max:'.\App\Support\RichText::MAX_LENGTH,
            'link_url' => 'nullable|string|max:2048',
            'source_url' => 'nullable|url|max:191',
            'images' => 'nullable|array|max:'.PostWriter::MAX_IMAGES,
            'images.*' => 'file|max:10240',
            'remote_images' => 'nullable|array|max:'.PostWriter::MAX_IMAGES,
            'remote_images.*' => 'string|max:4096',
            'audio' => 'nullable|file|max:25600',
            'files' => 'nullable|array|max:'.PostWriter::MAX_FILES,
            'files.*' => 'file|max:20480',
            'video_upload' => 'nullable|string|max:40',
            'video_poster' => 'nullable|file|max:10240',
            'video_width' => 'nullable|integer|min:1|max:20000',
            'video_height' => 'nullable|integer|min:1|max:20000',
            'video_duration' => 'nullable|integer|min:0|max:1000000',
            'status' => 'nullable|in:published,draft',
            'category' => 'nullable|string|max:100',
            'hashtags' => 'nullable|string|max:500',
            'allow_comments' => 'nullable|boolean',
        ], [
            'images.*.max' => __('Each picture can be up to 10 MB.'),
            'audio.max' => __('Audio can be up to 25 MB.'),
            'files.*.max' => __('Each file can be up to 20 MB.'),
        ]);

        $article = $request->input('mode') === 'article';

        try {
            $input = [
                'title' => $article ? $request->input('title') : null,
                'body' => $article ? $request->input('html') : $request->input('body'),
                'body_format' => $article ? 'html' : 'markdown',
                'link_url' => $request->input('link_url'),
                'status' => $request->input('status', 'published'),
                'category' => $request->input('category'),
                'hashtags' => preg_split('/[\s,،]+/u', (string) $request->input('hashtags'), -1, PREG_SPLIT_NO_EMPTY),
                'allow_comments' => $request->boolean('allow_comments', true),
                'source_url' => $request->input('source_url'),
                'images' => array_map(fn ($f) => Uploads::fromUploadedFile($f, 'picture'), $request->file('images', [])),
                'image_urls' => $request->input('remote_images', []),
                'audio' => Uploads::fromUploadedFile($request->file('audio'), 'audio'),
                'video' => $request->filled('video_upload') ? [
                    'upload' => $request->input('video_upload'),
                    'poster' => Uploads::fromUploadedFile($request->file('video_poster'), 'picture'),
                    'width' => $request->integer('video_width'),
                    'height' => $request->integer('video_height'),
                    'duration' => $request->integer('video_duration'),
                ] : null,
                'files' => array_map(fn ($f) => Uploads::fromUploadedFile($f), $request->file('files', [])),
            ];
            if (! $input['hashtags']) {
                unset($input['hashtags']);
            }

            $writer = new PostWriter;
            $post = $writer->create($request->user(), $input);
        } catch (InvalidArgumentException $e) {
            return back()->withInput($request->except(['images', 'audio', 'files', 'video_poster']))->withErrors(['composer' => $e->getMessage()]);
        }

        $message = $post->status === 'published' ? __('Posted.') : __('Draft saved.');
        if ($writer->warnings) {
            $message .= ' '.implode(' ', $writer->warnings);
        }

        return redirect($post->url())->with('status', $message);
    }

    /**
     * Preview for a pasted link: a player for known providers, otherwise the page's title, text and picture.
     */
    public function preview(Request $request): JsonResponse
    {
        $url = (string) $request->query('url');
        if (! preg_match('~^https?://~i', $url) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return response()->json(['error' => 'Not a web address.'], 422);
        }

        $url = \App\Support\FacebookLink::normalise($url);
        $embed = Embed::detect($url);
        $out = ['url' => $url];

        if ($embed) {
            $out['embed'] = ['provider' => $embed['provider'], 'kind' => $embed['kind'], 'html' => (string) Embed::html($embed)];
        }

        if (! $embed || ! in_array($embed['kind'], ['video', 'audio', 'post'], true)) {
            try {
                $preview = LinkPreview::fetch($url, false);
                if ($preview) {
                    $out['preview'] = $preview;
                }
            } catch (Throwable $e) {
                $out['note'] = $e->getMessage();
            }
        }

        return response()->json($out);
    }

    /**
     * A picture added inside a rich article (button or paste). Returns its address.
     */
    public function inlineImage(Request $request): JsonResponse
    {
        $request->validate(['image' => 'required|file|max:10240']);

        try {
            $stored = Uploads::storeImage(Uploads::fromUploadedFile($request->file('image'), 'picture')['binary'], $request->file('image')->getClientOriginalName());
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['url' => asset($stored['path'])]);
    }
}
