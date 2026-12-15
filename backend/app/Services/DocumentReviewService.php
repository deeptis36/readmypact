<?php

namespace App\Services;

use SensitiveParameter;

class DocumentReviewService
{
    private const CHECKS = [
        ['risks', '/remaining (?:monthly )?(?:fees|payments)|early termination|liquidated damages|accelerat(?:e|ion)/iu',
            'Check whether ending the agreement makes future payments due.', 'If I leave early, how much would I still owe and how is that calculated?'],
        ['risks', '/automatically renew|auto[- ]?renew|rolls? over|renewed unless/iu',
            'Check the deadline to avoid another term.', 'When and how do I opt out of renewal?'],
        ['risks', '/sole discretion|without (?:prior )?notice|unilaterally|may (?:change|modify|revise)/iu',
            'Check who can change the agreement and what notice you receive.', 'Can I reject a change and leave without a penalty?'],
        ['risks', '/indemnif|waive|not liable|limitation of liability|hold harmless|binding arbitration/iu',
            'Check which costs, claims or dispute rights this clause could affect.', 'What losses must I cover, and is there a limit?'],
        ['pricing', '/₹|[$€£]|\b(?:INR|USD|EUR|GBP|Rs\.?|rupees?|fees?|pays?|payment|charges?|price|costs?|tax(?:es)?|GST|penalt(?:y|ies)|deposits?|refunds?)\b/iu',
            'Check the amount, payment schedule and any conditions on the charge.', 'What is my total cost including taxes, deposits and extra fees?'],
        ['exceptions', '/\b(?:except|unless|excluding|excludes?|excluded|subject to|not included|not covered|provided that|notwithstanding|only if|non[- ]?refundable)\b/iu',
            'This wording can narrow a promise or introduce a condition.', 'Which services or situations are excluded, and what would they cost separately?'],
        ['risks', '/cancel|terminat|written notice|notice period/iu',
            'Check the notice requirements separately from any fees that survive cancellation.', 'What must I do to cancel and when will billing actually stop?'],
        ['coverage', '/\b(?:provide[sd]?|deliver[s]?|includes?|entitled|covers?|obligations?|shall|must|maintenance)\b/iu',
            'Confirm the scope of this service or obligation.', 'What exactly will each party deliver, and by when?'],
    ];

    public function __construct(private GroqReview $groq) {}

    /**
     * @param  array<string,string>  $sources
     * @param  list<int>  $skipped
     * @return array{mode:string,findings:array,questions:array,missing:array,skipped:array}
     */
    public function review(#[SensitiveParameter] array $sources, array $skipped, string $mode): array
    {
        $review = match ($mode) {
            'groq' => $this->groq->analyze($sources),
            'questions' => $this->groq->suggestQuestions($sources, $skipped),
            default => $this->localReview($sources),
        };

        return $review + ['mode' => $mode, 'skipped' => $skipped];
    }

    /** @param array<string,string> $sources
     * @return array{findings:array,questions:array,missing:array}
     */
    private function localReview(#[SensitiveParameter] array $sources): array
    {
        $findings = [];
        $questions = [];
        $counts = [];
        $notice = $balance = null;
        foreach ($sources as $source => $text) {
            $section = '';
            foreach (preg_split('/(?<=[.!?;])\s+/u', $text) as $sentence) {
                if (preg_match('/\b(?:section|clause|article)\s+\d+(?:\.\d+)*\s*[:–-]/iu', $sentence, $heading)) {
                    $section = rtrim($heading[0], ':- ');
                }
                foreach (self::CHECKS as $index => [$category,$pattern,$explanation,$question]) {
                    if (($counts[$index] ?? 0) >= 3 || ! preg_match($pattern, $sentence, $match, PREG_OFFSET_CAPTURE)) {
                        continue;
                    }
                    $offset = mb_strlen(substr($sentence, 0, $match[0][1]));
                    $quote = mb_substr($sentence, max(0, $offset - 140), 440);
                    $citation = compact('source', 'quote', 'section');
                    if ($category === 'risks' && preg_match('/\bnotice\b/iu', $quote) && preg_match('/cancel|terminat/iu', $quote)) {
                        $notice ??= $citation;
                    }
                    if ($category === 'risks' && preg_match('/remaining (?:monthly )?(?:fees|payments)/iu', $quote)) {
                        $balance ??= $citation;
                    }
                    $findings[] = ['category' => $category, 'explanation' => $explanation, 'evidence' => [$citation]];
                    $questions[$index] = $question;
                    $counts[$index] = ($counts[$index] ?? 0) + 1;
                }
            }
        }
        if ($notice && $balance && $notice !== $balance) {
            array_unshift($findings, [
                'category' => 'risks',
                'explanation' => 'Giving notice may still leave you owing future payments. Ask which fees remain due after cancellation.',
                'evidence' => [$notice, $balance],
            ]);
        }
        $questions[] = 'Can you confirm the final terms and any referenced attachments in writing?';
        ksort($questions);

        return ['findings' => $findings, 'questions' => array_values($questions), 'missing' => []];
    }
}
