<?php

namespace App\Services\Edi\Core;

class EdiMessage
{
    protected string $senderId;
    protected string $receiverId;
    protected string $controlRef;
    protected string $messageType;
    protected string $messageVersion;
    protected string $messageRelease;
    protected array $bodySegments = [];
    protected string $syntax = 'UNOA';
    protected int $syntaxVersion = 2;
    protected string $senderQualifier = 'ZZZ';
    protected string $receiverQualifier = 'ZZZ';

    public function __construct(
        string $senderId,
        string $receiverId,
        string $messageType,
        string $messageVersion = 'D',
        string $messageRelease = '96A',
        ?string $controlRef = null,
        string $senderQualifier = 'ZZZ',
        string $receiverQualifier = 'ZZZ'
    ) {
        $this->senderId = strtoupper(trim($senderId));
        $this->receiverId = strtoupper(trim($receiverId));
        $this->messageType = strtoupper(trim($messageType));
        $this->messageVersion = strtoupper(trim($messageVersion));
        $this->messageRelease = strtoupper(trim($messageRelease));
        $this->controlRef = $controlRef ? strtoupper(trim($controlRef)) : ('REF' . date('ymdHis') . rand(10, 99));
        $this->senderQualifier = strtoupper(trim($senderQualifier ?: 'ZZZ'));
        $this->receiverQualifier = strtoupper(trim($receiverQualifier ?: 'ZZZ'));
    }

    public static function create(
        string $senderId,
        string $receiverId,
        string $messageType,
        string $messageVersion = 'D',
        string $messageRelease = '96A',
        ?string $controlRef = null,
        string $senderQualifier = 'ZZZ',
        string $receiverQualifier = 'ZZZ'
    ): self {
        return new self($senderId, $receiverId, $messageType, $messageVersion, $messageRelease, $controlRef, $senderQualifier, $receiverQualifier);
    }

    public function addSegment(EdiSegment $segment): self
    {
        $this->bodySegments[] = $segment;
        return $this;
    }

    public function addSegmentRaw(string $tag, array $elements = []): self
    {
        $this->bodySegments[] = new EdiSegment($tag, $elements);
        return $this;
    }

    public function getBodySegments(): array
    {
        return $this->bodySegments;
    }

    public function getControlReference(): string
    {
        return $this->controlRef;
    }

    /**
     * Compile the complete UN/EDIFACT interchange with exact segment counting.
     */
    public function compile(bool $addNewlines = true): string
    {
        $now = now();
        $dateStr = $now->format('ymd');
        $timeStr = $now->format('Hi');

        // 1. UNB (Interchange Header)
        $unb = new EdiSegment('UNB', [
            [$this->syntax, (string) $this->syntaxVersion],
            [$this->senderId, $this->senderQualifier],
            [$this->receiverId, $this->receiverQualifier],
            [$dateStr, $timeStr],
            $this->controlRef,
        ]);

        // 2. UNH (Message Header)
        $msgRef = substr($this->controlRef, -14);
        $unh = new EdiSegment('UNH', [
            $msgRef,
            [$this->messageType, $this->messageVersion, $this->messageRelease, 'UN'],
        ]);

        // Segment count starts with UNH (1) + body segments + UNT (1)
        $segmentCount = 1 + count($this->bodySegments) + 1;

        // 3. UNT (Message Trailer)
        $unt = new EdiSegment('UNT', [
            (string) $segmentCount,
            $msgRef,
        ]);

        // 4. UNZ (Interchange Trailer)
        $unz = new EdiSegment('UNZ', [
            '1', // 1 message in this interchange
            $this->controlRef,
        ]);

        $allSegments = array_merge([$unb, $unh], $this->bodySegments, [$unt, $unz]);

        $output = '';
        foreach ($allSegments as $seg) {
            $output .= $seg->render($addNewlines);
        }

        return $output;
    }

    /**
     * Total segment count of entire interchange including UNB and UNZ.
     */
    public function totalInterchangeSegmentsCount(): int
    {
        return 1 + 1 + count($this->bodySegments) + 1 + 1;
    }

    public function __toString(): string
    {
        return $this->compile(true);
    }
}
