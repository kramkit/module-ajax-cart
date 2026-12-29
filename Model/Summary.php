<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model;

class Summary
{
    /**
     * Prepare plain text for the dialog without rendering CMS directives or Page Builder markup.
     *
     * @param string $text
     * @return string
     */
    public function plain(string $text): string
    {
        if (str_contains($text, '{{') || str_contains($text, 'data-content-type=')) {
            return '';
        }
        $text = (string)preg_replace('/<(?:script|style)\b[^>]*>.*?<\/(?:script|style)>/is', ' ', $text);
        $text = (string)preg_replace('/<(?:br\b[^>]*|\/p|\/li)>/i', ' ', $text);
        // The JSON value is displayed with textContent, so a shopper should see the decoded characters.
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged
        $plain = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = trim((string)preg_replace('/\s+/u', ' ', $plain));
        return mb_strlen($plain) > 280 ? mb_substr($plain, 0, 279) . '…' : $plain;
    }
}
