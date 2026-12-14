<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors;

/** خطاهای نیرا طبق جدول خطای مستند NRS (1405-03-18) و الحاقیه؛ متن کاربر در resources/lang/{locale}/nira.php */
enum NiraError: string
{
    case Transport = 'transport';
    case UnexpectedResponse = 'unexpected_response';
    case Unknown = 'unknown';
    case InvalidAccount = 'invalid_account';
    case OutcomeUnknown = 'outcome_unknown';

    case FlightClosed = 'flight_closed';
    case SalesRestricted = 'sales_restricted';
    case ClassClosed = 'class_closed';
    case InvalidFlight = 'invalid_flight';
    case InvalidRoute = 'invalid_route';
    case NotEnoughCredit = 'not_enough_credit';
    case ForeignNationalClass = 'foreign_national_class';
    case NationalIdNotAllowed = 'national_id_not_allowed';
    case InvalidDocumentNumber = 'invalid_document_number';
    case DuplicateDocument = 'duplicate_document';
    case InvalidPassport = 'invalid_passport';
    case PassportRequired = 'passport_required';
    case DocumentsRequired = 'documents_required';
    case PassengerRestricted = 'passenger_restricted';
    case InvalidPassengerName = 'invalid_passenger_name';
    case InvalidContact = 'invalid_contact';
    case ChildWithoutAdult = 'child_without_adult';
    case AccessDenied = 'access_denied';
    case AccountExpired = 'account_expired';
    case InvalidCredentials = 'invalid_credentials';
    case SalesChannelNotAllowed = 'sales_channel_not_allowed';
    case UserNotRegistered = 'user_not_registered';
    case ReservationFailed = 'reservation_failed';
    case InvalidTicketNumber = 'invalid_ticket_number';
    case TicketNotFound = 'ticket_not_found';
    case PnrAlreadyTicketed = 'pnr_already_ticketed';
    case PnrCancelled = 'pnr_cancelled';
    case AlreadyCancelled = 'already_cancelled';
    case NoElectronicTicket = 'no_electronic_ticket';
    case IncorrectReturnFare = 'incorrect_return_fare';
    case TotalPriceMismatch = 'total_price_mismatch';

    /**
     * ترتیب مهم است: الگوی خاص‌تر جلوتر (مثلاً خطای اتباع داخل «Reservation Failure-…» می‌آید).
     * متن نیرا گاهی غلط املایی دارد (Failur، accompnay)؛ الگوها با همان هم می‌خوانند.
     */
    private const PATTERNS = [
        ['restricted for foreign national', self::ForeignNationalClass],
        ['checktotalprice', self::TotalPriceMismatch],
        ['not enough credit', self::NotEnoughCredit],
        ['flight closed', self::FlightClosed],
        ['point of sales restricted', self::SalesRestricted],
        ['class is closed', self::ClassClosed],
        ['class closed', self::ClassClosed],
        ['invalid flight', self::InvalidFlight],
        ['invaliddestination', self::InvalidRoute],
        ['invalid destination', self::InvalidRoute],
        ['national ids are not allowed', self::NationalIdNotAllowed],
        ['invalid docs number', self::InvalidDocumentNumber],
        ['duplicate national code', self::DuplicateDocument],
        ['duplicate docs', self::DuplicateDocument],
        ['invalid passport', self::InvalidPassport],
        ['passport docs ssr is mandatory', self::PassportRequired],
        ['ssr passport', self::PassportRequired],
        ['ssr docs is mandatory', self::DocumentsRequired],
        ['positive covid', self::PassengerRestricted],
        ['docs restricted', self::PassengerRestricted],
        ['invalid passenger name', self::InvalidPassengerName],
        ['incorrect passenger name', self::InvalidPassengerName],
        ['invalid passengers contact', self::InvalidContact],
        ['incorrect contact', self::InvalidContact],
        ['without parent', self::ChildWithoutAdult],
        ['each adult can accomp', self::ChildWithoutAdult],
        ['access denied', self::AccessDenied],
        ['account has been expired', self::AccountExpired],
        ['invalid user name', self::InvalidCredentials],
        ['incorrect password', self::InvalidCredentials],
        ['sales channel not allowed', self::SalesChannelNotAllowed],
        ['remote user not registered', self::UserNotRegistered],
        // مستند: «!SIGN» = رمز/کاربر وب‌سرویس (پسوند WS) درست نیست
        ['!sign', self::InvalidCredentials],
        ['reservation failur', self::ReservationFailed],
        ['invalid ticket number', self::InvalidTicketNumber],
        ['ticket number not found', self::TicketNotFound],
        ['already ticketed', self::PnrAlreadyTicketed],
        ['pnr is cancelled', self::PnrCancelled],
        ['already cancelled', self::AlreadyCancelled],
        ['no electronic ticket', self::NoElectronicTicket],
        ['incorrect return fare', self::IncorrectReturnFare],
    ];

    public static function fromMessage(string $message): self
    {
        $message = strtolower((string) preg_replace('/\s+/', ' ', $message));

        foreach (self::PATTERNS as [$needle, $error]) {
            if (str_contains($message, $needle)) {
                return $error;
            }
        }

        return self::Unknown;
    }

    public function translationKey(): string
    {
        return 'nira.errors.' . $this->value;
    }
}
