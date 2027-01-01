<?php

namespace App\Support;

use App\Models\LearningActivity;

final class LearningActivityIcon
{
    public static function for(string $type, ?LearningActivity $activity = null): array
    {
        return match ($type) {
            'video', 'interactive_video' => match (parse_url($activity?->video_url ?? '', PHP_URL_HOST)) {
                'youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be',
                'youtube-nocookie.com', 'www.youtube-nocookie.com' => ['bxl-youtube', 'red'],
                'player.vimeo.com', 'vimeo.com', 'www.vimeo.com' => ['bxl-vimeo', 'blue'],
                default => ['bxs-video', 'red'],
            },
            'file' => match (strtolower(pathinfo($activity?->filename ?? $activity?->path ?? '', PATHINFO_EXTENSION))) {
                'pdf' => ['bxs-file-pdf', 'red'],
                'doc', 'docx' => ['bxs-file-doc', 'blue'],
                'xls', 'xlsx' => ['bxs-spreadsheet', 'teal'],
                'ppt', 'pptx' => ['bxs-slideshow', 'amber'],
                'zip' => ['bxs-file-archive', 'violet'],
                'txt' => ['bxs-file-txt', 'slate'],
                default => ['bxs-file-blank', 'blue'],
            },
            'quiz' => ['bxs-check-square', 'violet'],
            'assignment' => ['bxs-notepad', 'amber'],
            'mini_project' => ['bxs-layer', 'violet'],
            'label' => ['bxs-book-content', 'teal'],
            'link' => ['bx-link', 'blue'],
            'coaching' => ['bxs-conversation', 'teal'],
            'certificate' => ['bxs-medal', 'amber'],
            'attendance' => ['bxs-calendar-check', 'teal'],
            default => ['bxs-file-blank', 'slate'],
        };
    }
}
