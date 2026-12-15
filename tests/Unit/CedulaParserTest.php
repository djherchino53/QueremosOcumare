<?php

namespace Tests\Unit;

use App\Support\CedulaParser;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class CedulaParserTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_reads_a_clean_cedula(): void
    {
        $text = <<<TXT
        REPÚBLICA BOLIVARIANA DE VENEZUELA
        CÉDULA DE IDENTIDAD
        V 12.345.678
        APELLIDOS PÉREZ GÓMEZ
        NOMBRES ANA MARÍA
        F. NACIMIENTO 03/07/1985   EDO. CIVIL S
        F. EXPEDICIÓN 10/01/2020   F. VENCIMIENTO 10/01/2030
        TXT;

        $this->assertSame([
            'dni' => 'V-12345678',
            'first_names' => 'Ana María',
            'last_names' => 'Pérez Gómez',
            'birth_date' => '1985-07-03',
        ], CedulaParser::parse($text));
    }

    public function test_values_on_the_line_below_the_labels(): void
    {
        $text = "CEDULA DE IDENTIDAD\nE-84.123.456\nAPELLIDOS\nRODRÍGUEZ\nNOMBRES:\nJOSÉ LUIS\nF. NACIMIENTO   EDO. CIVIL\n28/02/1960   C";

        $data = CedulaParser::parse($text);
        $this->assertSame('E-84123456', $data['dni']);
        $this->assertSame('Rodríguez', $data['last_names']);
        $this->assertSame('José Luis', $data['first_names']);
        $this->assertSame('1960-02-28', $data['birth_date']);
    }

    public function test_tolerates_ocr_noise(): void
    {
        // Típico de una foto: V leída como "Y", basura entre líneas, labels con ':' y signos sueltos.
        $text = "REPUBL1CA B0LIVARIANA\n~ Y 9.876.543 |\nAPELLIDOS: |LÓPEZ_ 2\n,.\nNOMBRES . CARLOS ' ";

        $data = CedulaParser::parse($text);
        $this->assertSame('V-9876543', $data['dni']);
        $this->assertSame('López', $data['last_names']);
        $this->assertSame('Carlos', $data['first_names']);
        $this->assertNull($data['birth_date']);
    }

    public function test_without_birth_label_takes_the_oldest_valid_date(): void
    {
        $text = "V 20.111.222\n15/05/2019 15/05/2029\n01/12/1999\n31/02/1950";

        $this->assertSame('1999-12-01', CedulaParser::parse($text)['birth_date']);
    }

    public function test_number_without_letter_but_with_dots_is_venezuelan(): void
    {
        $this->assertSame('V-7654321', CedulaParser::parse("CEDULA\n7.654.321")['dni']);
    }

    public function test_unreadable_text_returns_nulls(): void
    {
        $this->assertSame(
            ['dni' => null, 'first_names' => null, 'last_names' => null, 'birth_date' => null],
            CedulaParser::parse("~~~ ### \n 12/34 \n")
        );
    }

    public function test_ignores_future_and_impossible_birth_dates(): void
    {
        $this->assertNull(CedulaParser::parse("F. NACIMIENTO 01/01/2099")['birth_date']);
        $this->assertNull(CedulaParser::parse("F. NACIMIENTO 31/02/1990")['birth_date']);
    }

    public function test_keeps_enie_and_accents_and_skips_accented_labels(): void
    {
        $data = CedulaParser::parse("CÉDULA DE IDENTIDAD\nV 15.000.111\nAPELLIDOS\nCÉDULA MUÑOZ IBÁÑEZ\nNOMBRES\nINÉS");

        $this->assertSame('Muñoz Ibáñez', $data['last_names']);
        $this->assertSame('Inés', $data['first_names']);
    }

    public function test_normalize_dni(): void
    {
        $this->assertSame('V-12345678', CedulaParser::normalizeDni('v 12.345.678'));
        $this->assertSame('E-84123456', CedulaParser::normalizeDni('E-84123456'));
        $this->assertSame('V-12345678', CedulaParser::normalizeDni('12345678'));
        $this->assertNull(CedulaParser::normalizeDni('1234'));
        $this->assertNull(CedulaParser::normalizeDni('1234567890'));
        $this->assertNull(CedulaParser::normalizeDni(''));
    }
}
