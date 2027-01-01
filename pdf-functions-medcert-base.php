<?php
require_once __DIR__ . '/clinic-letterhead.php';

abstract class MedicalCertificatePDF extends FPDF
{
	protected $medcert_info;
	protected $certificateTitle;

	function setVars($medcert_info)
	{
		$this->medcert_info = $medcert_info;
	}

	function Header()
	{
		if (($this->medcert_info['include_letterhead'] ?? '1') === '1') {
			$this->drawLetterhead();
		}

		// Keep the certificate in the same position for preprinted stationery.
		$this->SetY($this->tMargin + 65);
		$this->SetFont('Arial', '', 12);
		$this->Write(5, $this->medcert_info['date']);
		$this->Ln(10);
		$this->SetFont('Arial', 'B', 20);
		$titleWidth = $this->GetStringWidth($this->certificateTitle) + 6;
		$this->SetX((200 - $titleWidth) / 2);
		$this->Cell($titleWidth, 9, $this->certificateTitle);
		$this->Ln(20);
	}

	function Footer()
	{
		$this->Ln(6);
		$this->Image(__DIR__ . '/mahima-sign.png', $this->lMargin + 4, $this->GetY(), 20);
		$this->Ln(21);
		$this->SetFont('Arial', 'B', 12);
		$this->Cell(70, 7, 'Dr. Mahima Anurag');
	}

	private function drawLetterhead()
	{
		$columns = clinicLetterhead();
		foreach ([0 => 13, 2 => 143] as $column => $x) {
			foreach ($columns[$column] as $i => $line) {
				$accent = $i === 0 || $i === 4;
				$this->SetTextColor(...($accent ? [159, 31, 82] : [48, 55, 63]));
				$this->SetFont('Arial', $accent ? 'B' : '', $i === 0 ? 11 : 8.5);
				$this->SetXY($x, 13 + 4.6 * $i + ($i >= 4 ? 2 : 0));
				$this->Cell(54, 4.6, $line);
			}
		}
		foreach ($columns[1] as $i => $line) {
			$this->SetXY(67, [14, 23, 31, 36, 42][$i]);
			$this->SetTextColor(...($i === 0 ? [159, 31, 82] : [48, 55, 63]));
			$this->SetFont('Arial', ['B', 'I', '', '', 'B'][$i], [21, 10, 9, 9, 10][$i]);
			$this->Cell(76, 6, $line, 0, 0, 'C');
		}
		$this->SetDrawColor(159, 31, 82);
		$this->SetLineWidth(0.65);
		$this->Line(13, 55, 197, 55);
		$this->SetDrawColor(0);
		$this->SetLineWidth(0.2);
		$this->SetTextColor(0);
	}
}
