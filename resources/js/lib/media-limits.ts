/** WhatsApp limits per file kind (same as App\Models\Media::KINDS): checked before uploading, the server checks again. */
export const MEDIA_LIMITS: Record<string, { ext: string[]; maxMb: number }> = {
    image: { ext: ['jpg', 'jpeg', 'png', 'webp'], maxMb: 5 },
    video: { ext: ['mp4', '3gp'], maxMb: 16 },
    audio: { ext: ['mp3', 'ogg', 'opus', 'm4a', 'aac', 'amr'], maxMb: 16 },
    document: { ext: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'zip'], maxMb: 45 },
};

type T = (key: string, vars?: Record<string, string | number>) => string;

/** The first problem with these files (unsupported type or over the WhatsApp size limit), or null when all can be uploaded. */
export function uploadProblem(files: FileList | File[], t: T): string | null {
    for (const f of Array.from(files)) {
        const ext = (f.name.split('.').pop() ?? '').toLowerCase();
        const kind = Object.keys(MEDIA_LIMITS).find((k) => MEDIA_LIMITS[k].ext.includes(ext));

        if (!kind) {
            return t(':name: this file type is not supported by WhatsApp.', { name: f.name });
        }
        if (f.size > MEDIA_LIMITS[kind].maxMb * 1024 * 1024) {
            return t(':name is larger than :mb MB, the WhatsApp limit for this type.', { name: f.name, mb: MEDIA_LIMITS[kind].maxMb });
        }
    }

    return null;
}
