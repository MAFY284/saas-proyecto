<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use League\Flysystem\UnableToWriteFile;

final class ImageUpload
{
    public static function store(UploadedFile $file, string $category): string
    {
        $directory = 'img/'.$category;
        $path = $file->store($directory, 'public');

        if ($path === false) {
            throw UnableToWriteFile::atLocation($directory.'/'.$file->hashName());
        }

        return $path;
    }
}
