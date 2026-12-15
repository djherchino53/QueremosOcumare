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

    public function test_real_photo_with_unreadable_labels_uses_the_position(): void
    {
        // Texto que devolvió Tesseract con una foto real de una cédula actual, ya limpia de fondo.
        // Las etiquetas "APELLIDOS"/"NOMBRES" salen ilegibles ("amenos", "«ouenes"), la firma del
        // director aparece en la misma línea y "F. NACIMIENTO" queda debajo de la fecha.
        $text = <<<'TXT'
        REPUBLICA SOLIVARIANA DE VENEZUELA
        IDENTIDAD ,

        N CEDULA DE r
        N 033

        V 16.576.717
        amenos ABREU LIENDO -—i  Hendrieh Perdomo
        «ouenes HERNAN JOSE

        od
        ZA ——
        Di. 11/07/1985 SOLTERO "y —
        PE -. az F MACIMENTO
        == . Le
        : . 02/06 2026 06/2036 —_
        F. VENCIMIENTO y .

        E
        Se EXPEUR.am
        : ! e - L ,

        VENEZOLANO ., —
        TXT;

        $this->assertSame([
            'dni' => 'V-16576717',
            'first_names' => 'Hernan Jose',
            'last_names' => 'Abreu Liendo',
            'birth_date' => '1985-07-11',
        ], CedulaParser::parse($text));
    }

    public function test_photo_without_cleanup_keeps_what_it_can_read(): void
    {
        // La misma foto sin limpiar: el OCR pierde la línea de los nombres. No se inventa nada.
        $text = <<<'TXT'
        3 li a
        : — CEDULA DE IDENTIDAD
        V 16.576.717 033
        amos ABREU LIENDO Aa "os
        Dia
        — —-
        a
        a —
        -— —L. 11/07/1985 SOLTERO
        7 — Fmacmento — eocmi
        PA
        Le) 02/08/2026 06/2036
        a Ue - FEPEDÓN -— RVENCIMIENTO
        ABE,
        l -—. VENEZOLANO
        TXT;

        $data = CedulaParser::parse($text);
        $this->assertSame('V-16576717', $data['dni']);
        $this->assertSame('Abreu Liendo', $data['last_names']);
        $this->assertNull($data['first_names']);
        $this->assertSame('1985-07-11', $data['birth_date']);
    }

    public function test_without_labels_takes_the_two_uppercase_lines_after_the_number(): void
    {
        $text = "CEDULA DE IDENTIDAD\nHendrick Perdomo\nV 20.300.400\nxx GONZÁLEZ DE LA CRUZ ab\nmeh MARÍA JOSÉ Director\n01/02/1990 CASADA\nVENEZOLANA";

        $data = CedulaParser::parse($text);
        $this->assertSame('González De La Cruz', $data['last_names']);
        $this->assertSame('María José', $data['first_names']);
        $this->assertSame('1990-02-01', $data['birth_date']);
    }

    public function test_names_after_the_dates_are_not_taken(): void
    {
        // Solo hay una línea de nombre antes de las fechas: "VENEZOLANO" y lo de abajo no cuentan.
        $data = CedulaParser::parse("V 11.222.333\nRAMOS\n05/05/1975 SOLTERO\nVENEZOLANO\nPEDRO PABLO");

        $this->assertSame('Ramos', $data['last_names']);
        $this->assertNull($data['first_names']);
    }

    public function test_labels_read_with_small_errors_are_still_labels(): void
    {
        $data = CedulaParser::parse("V 9.000.001\nNOMBRE5 LUIS\nAPELLlDOS ROJAS");

        $this->assertSame('Rojas', $data['last_names']);
        $this->assertSame('Luis', $data['first_names']);
    }

    public function test_birth_label_below_the_date_wins_over_older_dates(): void
    {
        // Fecha de nacimiento con la etiqueta debajo (diseño actual); 1950 es basura del OCR.
        $text = "V 12.000.000\n01/01/1950 ~\nPEREZ\nANA\n11/07/1985 SOLTERO\nF MACIMENTO EDO CIVIL\n02/06/2026 06/2036";

        $this->assertSame('1985-07-11', CedulaParser::parse($text)['birth_date']);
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
