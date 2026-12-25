<?php

namespace FlareWeber\Builder;

use FlareWeber\Admin\ContentEditor;
use FlareWeber\Admin\InstallSettings;
use FlareWeber\Admin\ListingPages;
use Illuminate\Support\Facades\DB;

/** Page documents, kept with the page they belong to. */
class PageStore
{
    public const FIELD = 'fw_page';

    public function __construct(
        private readonly PageDocument $documents,
        private readonly RichText $richText,
        private readonly ListingPages $listings,
        private readonly ContentEditor $editor
    ) {
    }

    /** @return array<string, mixed>|null what was saved for the page */
    public function find(int $pageId): ?array
    {
        $doc = json_decode((string) $this->row($pageId)->value('field_value'), true);

        return is_array($doc) ? $this->documents->clean($doc) : null;
    }

    /**
     * The saved document, or one made from what the page is: a shop or blog
     * overview, or the text it held in another theme.
     *
     * @return array<string, mixed>
     */
    public function document(int $pageId): array
    {
        $doc = $this->find($pageId);
        if ($doc !== null) {
            return $doc;
        }

        $kind = $this->kind($pageId);
        if ($kind !== 'page') {
            return $this->documents->clean(['sections' => [['id' => 'slisting', 'type' => $kind . '-listing', 'props' => ['heading' => $this->title($pageId)]]]]);
        }

        $row = DB::table('content')->where('id', $pageId)->first(['content', 'content_body']);
        $body = $this->richText->clean((string) preg_replace('/<module\b[^>]*>/i', '', (string) (($row->content ?? '') ?: ($row->content_body ?? ''))));

        return $this->documents->clean(['sections' => [['id' => 'stext', 'type' => 'content-text', 'props' => [
            'eyebrow' => '', 'heading' => $this->title($pageId), 'center' => false, 'body' => trim(strip_tags($body)) === '' ? '' : $body,
        ]]]]);
    }

    /**
     * @param array<string, mixed> $doc
     * @return array<string, mixed> the document as stored
     */
    public function save(int $pageId, array $doc): array
    {
        $doc = $this->documents->clean($doc);
        $json = (string) json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        DB::transaction(function () use ($pageId, $json) {
            $values = ['field_value' => $json, 'updated_at' => now()];
            if ($this->row($pageId)->exists()) {
                $this->row($pageId)->update($values);
            } else {
                DB::table('content_data')->insert($values + [
                    'rel_type' => 'content', 'rel_id' => $pageId, 'field_name' => self::FIELD, 'created_at' => now(),
                ]);
            }
            DB::table('content')->where('id', $pageId)->update(['updated_at' => now()]);
        });
        $this->editor->clearCache();

        return $doc;
    }

    /** @return string shop, blog or page */
    public function kind(int $pageId): string
    {
        return match ($pageId) {
            $this->listings->find('product') => 'shop',
            $this->listings->find('post') => 'blog',
            default => 'page',
        };
    }

    /** Links to a page are stored by its address, so they follow when that changes. */
    public function pageMoved(string $from, string $to): void
    {
        if ($from === '' || $from === $to) {
            return;
        }
        $swap = fn (string $json) => (string) preg_replace('/(?<=page:)' . preg_quote($from, '/') . '(?=["\\\\#])/', $to, $json);

        foreach (DB::table('content_data')->where('field_name', self::FIELD)->where('field_value', 'like', '%page:' . $from . '%')->get(['id', 'field_value']) as $row) {
            DB::table('content_data')->where('id', $row->id)->update(['field_value' => $swap($row->field_value)]);
        }
        $design = (string) app()->option_manager->get(Design::OPTION_KEY, Design::OPTION_GROUP);
        if ($swap($design) !== $design) {
            app()->option_manager->save(['option_key' => Design::OPTION_KEY, 'option_group' => Design::OPTION_GROUP, 'option_value' => $swap($design)]);
        }
    }

    /** The builder shows and publishes pages only while its theme is the active one. */
    public static function active(): bool
    {
        return InstallSettings::template() === Theme::NAME;
    }

    private function title(int $pageId): string
    {
        return (string) DB::table('content')->where('id', $pageId)->value('title');
    }

    private function row(int $pageId): \Illuminate\Database\Query\Builder
    {
        return DB::table('content_data')->where('rel_type', 'content')->where('rel_id', $pageId)->where('field_name', self::FIELD);
    }
}
