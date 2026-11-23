<?php declare(strict_types=1);

namespace DG\Fio;


/**
 * Foreign payment to an IBAN in the currency of the sender's account (ForeignTransaction), e.g. CZK to a Slovak account.
 */
final class ForeignPayment extends Payment
{
	public const
		ChargesOur = '470501',
		ChargesBen = '470502',
		ChargesSha = '470503';

	public const MaxMessageLength = 140;
	private const RemittanceLines = 4;

	public readonly string $iban;
	public readonly string $bic;
	public readonly string $amount;
	public readonly string $recipientName;
	public readonly string $recipientStreet;
	public readonly string $recipientCity;
	public readonly string $recipientCountry;
	public readonly string $message;
	public readonly string $date;
	public readonly ?string $comment;


	/**
	 * @throws \InvalidArgumentException
	 */
	public function __construct(
		string $iban,
		string $bic,
		float $amount,
		string $recipientName,
		string $recipientStreet,
		string $recipientCity,
		string $recipientCountry,
		string $message,
		/** @var string three-digit payment title from the Fio code list, e.g. 384 for education services */
		public readonly string $paymentReason,
		public readonly string $charges = self::ChargesSha,
		?string $date = null,
		?string $comment = null,
		/** confirms the intended currency; the order is always in the currency of the sender's account */
		public readonly ?string $currency = null,
	) {
		if (!in_array($charges, [self::ChargesOur, self::ChargesBen, self::ChargesSha], true)) {
			throw new \InvalidArgumentException("Unknown charges '$charges'.");
		} elseif (!preg_match('~^\d{3}$~', $paymentReason)) {
			throw new \InvalidArgumentException("Payment reason must be three digits, '$paymentReason' given.");
		}
		$this->iban = BankAccount::normalizeIban($iban);
		$this->bic = BankAccount::normalizeBic($bic);
		$this->amount = self::formatAmount($amount);
		$this->recipientName = self::validateSwiftText($recipientName, 35, 'Recipient name')
			?? throw new \InvalidArgumentException('Recipient name is required.');
		$this->recipientStreet = self::validateSwiftText($recipientStreet, 35, 'Recipient street')
			?? throw new \InvalidArgumentException('Recipient street is required.');
		$this->recipientCity = self::validateSwiftText($recipientCity, 35, 'Recipient city')
			?? throw new \InvalidArgumentException('Recipient city is required.');
		$this->recipientCountry = self::validateCountry($recipientCountry)
			?? throw new \InvalidArgumentException('Recipient country is required.');
		$this->message = self::validateSwiftText($message, self::MaxMessageLength, 'Message for recipient')
			?? throw new \InvalidArgumentException('Message for recipient is required.');
		$this->date = self::validateDate($date ?? self::today());
		$this->comment = self::validateText($comment, self::MaxCommentLength, 'Comment');
	}


	public function writeXml(\XMLWriter $writer, Account $from): void
	{
		self::assertCurrency($this->currency, $from);
		$lines = self::splitMessage($this->message, self::RemittanceLines);
		self::writeElements($writer, 'ForeignTransaction', [
			'accountFrom' => $from->number,
			'currency' => $from->currency,
			'amount' => $this->amount,
			'accountTo' => $this->iban,
			'bic' => $this->bic,
			'date' => $this->date,
			'comment' => $this->comment,
			'benefName' => $this->recipientName,
			'benefStreet' => $this->recipientStreet,
			'benefCity' => $this->recipientCity,
			'benefCountry' => $this->recipientCountry,
			'remittanceInfo1' => $lines[0],
			'remittanceInfo2' => $lines[1] ?? null,
			'remittanceInfo3' => $lines[2] ?? null,
			'remittanceInfo4' => $lines[3] ?? null,
			'detailsOfCharges' => $this->charges,
			'paymentReason' => $this->paymentReason,
		]);
	}


	public function getFingerprint(): string
	{
		return implode('|', ['foreign', $this->iban, $this->amount, $this->date]);
	}


	public function toArray(): array
	{
		return array_filter([
			'iban' => $this->iban,
			'bic' => $this->bic,
			'amount' => $this->amount,
			'date' => $this->date,
			'recipientName' => $this->recipientName,
			'recipientCountry' => $this->recipientCountry,
			'message' => $this->message,
			'charges' => $this->charges,
			'paymentReason' => $this->paymentReason,
			'comment' => $this->comment,
		], static fn($value) => $value !== null);
	}
}
