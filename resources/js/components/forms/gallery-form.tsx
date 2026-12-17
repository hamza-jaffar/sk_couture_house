import { upload } from '@/actions/Modules/Gallery/Http/Controllers/GalleryController';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import InputError from '@/components/ui/input-error';
import { Label } from '@/components/ui/label';
import type { GalleryMedia } from '@/types';
import { useHttp } from '@inertiajs/react';
import { File as FileIcon, Upload, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import { toast } from 'sonner';

type Props = {
    maxFiles?: number;
    onUploadSuccess?: (files: GalleryMedia[]) => void;
};

type UploadResponse = {
    media: GalleryMedia[];
};

function formatFileSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    const units = ['KB', 'MB', 'GB', 'TB'];
    let size = bytes / 1024;
    let unitIndex = 0;

    while (size >= 1024 && unitIndex < units.length - 1) {
        size /= 1024;
        unitIndex += 1;
    }

    return `${size.toFixed(size < 10 ? 1 : 0)} ${units[unitIndex]}`;
}

export default function GalleryForm({ maxFiles = 10, onUploadSuccess }: Props) {
    const [isDragging, setIsDragging] = useState(false);
    const [fileInputKey, setFileInputKey] = useState(0);
    const [requestError, setRequestError] = useState<string | null>(null);
    const { data, setData, post, processing, progress, errors, reset } =
        useHttp<{ files: File[] }, UploadResponse>({ files: [] });

    const fileErrors = useMemo(
        () =>
            Object.entries(errors)
                .filter(
                    ([field]) =>
                        field === 'files' || /^files\.\d+$/.test(field),
                )
                .map(([field, message]) => {
                    const fileIndex = /^files\.(\d+)$/.exec(field)?.[1];
                    const fileName =
                        fileIndex === undefined
                            ? undefined
                            : data.files[Number(fileIndex)]?.name;

                    return {
                        field,
                        message: fileName
                            ? `${fileName}: ${message}`
                            : message,
                    };
                }),
        [data.files, errors],
    );

    function addFiles(selectedFiles: FileList | File[]) {
        const files = Array.from(selectedFiles);

        if (files.length > 0) {
            if (data.files.length + files.length > maxFiles) {
                toast.error(
                    `Select no more than ${maxFiles} ${maxFiles === 1 ? 'file' : 'files'}.`,
                );
            } else {
                setData('files', [...data.files, ...files]);
            }
        }

        setFileInputKey((key) => key + 1);
    }

    function submit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setRequestError(null);

        void post(upload.url(), {
            onSuccess: (response) => {
                reset();
                setFileInputKey((key) => key + 1);
                toast.success(
                    `${response.media.length} ${response.media.length === 1 ? 'file' : 'files'} uploaded successfully.`,
                );
                onUploadSuccess?.(response.media);
            },
            onHttpException: (response) => {
                setRequestError(
                    response.status === 413
                        ? 'The total upload is too large for the server to process. Try fewer or smaller files.'
                        : 'The server could not process this upload. Please try again or contact support.',
                );
            },
            onNetworkError: () => {
                setRequestError(
                    'A network error prevented the files from being uploaded. Check your connection and try again.',
                );
            },
        }).catch(() => {
            toast.error('The upload failed. Review the message below and try again.');
        });
    }

    return (
        <Card>
            <CardContent>
                <form onSubmit={submit} className="flex flex-col gap-4">
                    <div className="flex flex-col gap-1">
                        <h2 className="font-semibold">Upload files</h2>
                        <p className="text-sm text-muted-foreground">
                            Select up to 10 files, up to 50 MB each. All file
                            types are supported.
                        </p>
                    </div>

                    <div
                        onDragEnter={(event) => {
                            event.preventDefault();
                            setIsDragging(true);
                        }}
                        onDragOver={(event) => {
                            event.preventDefault();
                            setIsDragging(true);
                        }}
                        onDragLeave={(event) => {
                            if (
                                !event.currentTarget.contains(
                                    event.relatedTarget as Node | null,
                                )
                            ) {
                                setIsDragging(false);
                            }
                        }}
                        onDrop={(event) => {
                            event.preventDefault();
                            setIsDragging(false);
                            addFiles(event.dataTransfer.files);
                        }}
                        className={`rounded-xl border border-dashed p-6 text-center transition-colors ${
                            isDragging
                                ? 'border-primary bg-primary/5'
                                : 'border-border hover:bg-muted/40'
                        }`}
                    >
                        <input
                            key={fileInputKey}
                            id="gallery-files"
                            type="file"
                            multiple={maxFiles > 1}
                            className="sr-only"
                            onChange={(event) => {
                                if (event.currentTarget.files) {
                                    addFiles(event.currentTarget.files);
                                }
                            }}
                        />
                        <Label
                            htmlFor="gallery-files"
                            className="mx-auto flex max-w-lg cursor-pointer flex-col items-center gap-2"
                        >
                            <span className="flex size-11 items-center justify-center rounded-full bg-muted">
                                <Upload className="size-5 text-muted-foreground" />
                            </span>
                            <span className="font-medium">
                                Drop files here or browse
                            </span>
                            <span className="text-xs text-muted-foreground">
                                Active files are public. Deleting a file moves
                                it out of public storage until restored.
                            </span>
                        </Label>
                    </div>
                    {fileErrors.length > 0 && (
                        <ul role="alert" className="space-y-1">
                            {fileErrors.map(({ field, message }) => (
                                <li key={field}>
                                    <InputError message={message} />
                                </li>
                            ))}
                        </ul>
                    )}
                    {requestError && (
                        <div role="alert">
                            <InputError message={requestError} />
                        </div>
                    )}

                    {data.files.length > 0 && (
                        <ul className="divide-y rounded-lg border">
                            {data.files.map((file, fileIndex) => (
                                <li
                                    key={`${file.name}-${file.size}-${file.lastModified}-${fileIndex}`}
                                    className="flex min-w-0 items-center gap-3 p-3"
                                >
                                    <FileIcon className="size-4 shrink-0 text-muted-foreground" />
                                    <span className="min-w-0 flex-1 truncate text-sm">
                                        {file.name}
                                    </span>
                                    <span className="shrink-0 text-xs text-muted-foreground">
                                        {formatFileSize(file.size)}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        aria-label={`Remove ${file.name}`}
                                        disabled={processing}
                                        onClick={() =>
                                            setData(
                                                'files',
                                                data.files.filter(
                                                    (_, index) =>
                                                        index !== fileIndex,
                                                ),
                                            )
                                        }
                                    >
                                        <X />
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}

                    {progress && (
                        <div className="flex flex-col gap-1">
                            <div className="flex justify-between text-xs text-muted-foreground">
                                <span>Uploading</span>
                                <span>{progress.percentage}%</span>
                            </div>
                            <progress
                                className="h-2 w-full accent-primary"
                                value={progress.percentage}
                                max="100"
                                aria-label="Upload progress"
                            />
                        </div>
                    )}

                    <div className="flex justify-end">
                        <Button
                            type="submit"
                            disabled={processing || data.files.length === 0}
                        >
                            <Upload />
                            {processing
                                ? 'Uploading...'
                                : `Upload ${data.files.length || ''} ${data.files.length === 1 ? 'file' : 'files'}`}
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}
