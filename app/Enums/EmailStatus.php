<?php

namespace App\Enums;

enum EmailStatus: string
{
    /** Handed to the mail provider, which accepted it. */
    case Sent = 'sent';

    /** The client's mail server confirmed it received the email. */
    case Delivered = 'delivered';

    /** The client's mail server refused it, for example because the address doesn't exist. */
    case Bounced = 'bounced';

    /** The client marked it as spam. */
    case Complained = 'complained';

    /** It never left: the mail provider refused it or couldn't be reached. */
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Sent',
            self::Delivered => 'Delivered',
            self::Bounced => 'Bounced',
            self::Complained => 'Marked as spam',
            self::Failed => 'Failed',
        };
    }
}
