<?php declare(strict_types=1);

namespace DG\Fio;


/**
 * SEPA payment in EUR to an IBAN (T2Transaction, "europlatba").
 */
final class SepaPayment extends Payment
{
	public const
		Standard = '431008',
		Priority = '431009',
		Instant = '431018';

	public const MaxMessageLength = 105;
	private const RemittanceLines = 3;

	public readonly string $iban;
	public readonly ?string $bic;
	public readonly string $amount;
	public readonly string $recipientName;
	public readonly ?string $recipientStreet;
	public readonly ?string $recipientCity;
	public readonly ?string $recipientCountry;
	public readonly string $date;
	public readonly ?string $variableSymbol;
	public readonly ?string $constantSymbol;
	public readonly ?string $specificSymbol;
	public readonly ?string $message;
	public readonly ?string $comment;


	/**
	 * @throws \InvalidArgumentException
	 */
	public function __construct(
		string $iban,
		float $amount,
		string $recipientName,
		?string $bic = null,
		?string $recipientStreet = null,
		?string $recipientCity = null,
		?string $recipientCountry = null,
		?string $date = null,
		?string $variableSymbol = null,
		?string $constantSymbol = null,
		?string $specificSymbol = null,
		?string $message = null,
		?string $comment = null,
		public readonly string $paymentType = self::Standard,
	) {
		if (!in_array($paymentType, [self::Standard, self::Priority, self::Instant], true)) {
			throw new \InvalidArgumentException("Unknown payment type '$paymentType'.");
		}
		$this->iban = BankAccount::normalizeIban($iban);
		$this->bic = $bic === null || trim($bic) === '' ? null : BankAccount::normalizeBic($bic);
		$this->amount = self::formatAmount($amount);
		$this->recipientName = self::validateSwiftText($recipientName, 35, 'Recipient name')
			?? throw new \InvalidArgumentException('Recipient name is required.');
		$this->recipientStreet = self::validateSwiftText($recipientStreet, 35, 'Recipient street');
		$this->recipientCity = self::validateSwiftText($recipientCity, 35, 'Recipient city');
		$this->recipientCountry = self::validateCountry($recipientCountry);
		$this->date = self::validateDate($date ?? self::today());
		$this->variableSymbol = self::validateSymbol($variableSymbol, 10, 'Variable symbol');
		$this->constantSymbol = self::validateSymbol($constantSymbol, 4, 'Constant symbol');
		$this->specificSymbol = self::validateSymbol($specificSymbol, 10, 'Specific symbol');
		$this->message = self::validateSwiftText($message, self::MaxMessageLength, 'Message for recipient');
		$this->comment = self::validateText($comment, self::MaxCommentLength, 'Comment');
	}


	public function writeXml(\XMLWriter $writer, Account $from): void
	{
		if ($from->currency !== 'EUR') {
			throw new \InvalidArgumentException("SEPA payments can be sent only from a EUR account, this account is in $from->currency.");
		}

		$lines = self::splitMessage($this->message, self::RemittanceLines);
		self::writeElements($writer, 'T2Transaction', [
			'accountFrom' => $from->number,
			'currency' => $from->currency,
			'amount' => $this->amount,
			'accountTo' => $this->iban,
			'ks' => $this->constantSymbol,
			'vs' => $this->variableSymbol,
			'ss' => $this->specificSymbol,
			'bic' => $this->bic,
			'date' => $this->date,
			'comment' => $this->comment,
			'benefName' => $this->recipientName,
			'benefStreet' => $this->recipientStreet,
			'benefCity' => $this->recipientCity,
			'benefCountry' => $this->recipientCountry,
			'remittanceInfo1' => $lines[0] ?? null,
			'remittanceInfo2' => $lines[1] ?? null,
			'remittanceInfo3' => $lines[2] ?? null,
			'paymentType' => $this->paymentType,
		]);
	}


	public function getFingerprint(): string
	{
		return implode('|', ['sepa', $this->iban, $this->amount, $this->variableSymbol, $this->date]);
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
			'variableSymbol' => $this->variableSymbol,
			'constantSymbol' => $this->constantSymbol,
			'specificSymbol' => $this->specificSymbol,
			'message' => $this->message,
			'comment' => $this->comment,
		], static fn($value) => $value !== null);
	}
}
