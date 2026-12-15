<?php
/**
 * Minimal dependency-free XLSX writer.
 *
 * Builds a valid Office Open XML spreadsheet (one sheet, inline strings,
 * numbers as numeric cells) and streams it as a ZIP archive. No ZipArchive
 * extension is required: the ZIP container is written with stored entries.
 *
 * Layout note: worksheets are generated with right-to-left sheet view so the
 * exported Persian tables read naturally in Excel.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Xlsx
 */
class BAP_Xlsx {

	/**
	 * Build the workbook binary for a set of rows.
	 *
	 * @param string $sheet_name Sheet name (<=31 chars).
	 * @param array  $rows       Array of rows; each row is a list of scalars.
	 *                           Numeric values are written as numbers, others as inline strings.
	 * @return string ZIP binary.
	 */
	public static function build( $sheet_name, $rows ) {
		$sheet_name = self::sanitize_sheet_name( $sheet_name );
		$files      = array(
			'[Content_Types].xml'          => self::content_types(),
			'_rels/.rels'                  => self::root_rels(),
			'xl/workbook.xml'              => self::workbook( $sheet_name ),
			'xl/_rels/workbook.xml.rels'   => self::workbook_rels(),
			'xl/styles.xml'                => self::styles(),
			'xl/worksheets/sheet1.xml'     => self::sheet( $rows ),
		);
		return self::zip( $files );
	}

	/**
	 * Send XLSX download headers and output the workbook.
	 *
	 * @param string $filename  Base filename without extension.
	 * @param array  $rows      Rows.
	 * @param string $sheet_name Sheet name.
	 * @return void
	 */
	public static function output( $filename, $rows, $sheet_name = 'Sheet1' ) {
		$filename = sanitize_file_name( $filename ) . '-' . wp_date( 'Y-m-d' ) . '.xlsx';
		$bin      = self::build( $sheet_name, $rows );

		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode( $filename ) );
		header( 'Content-Transfer-Encoding: binary' );
		header( 'Content-Length: ' . strlen( $bin ) );
		echo $bin; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary download.
	}

	/**
	 * Escape a value for XML.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	protected static function xml_escape( $value ) {
		$value = (string) $value;
		// Strip control characters that are illegal in XML 1.0.
		$value = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value );
		return htmlspecialchars( $value, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}

	/**
	 * Sanitize a worksheet name (max 31 chars, no []:*?/\).
	 *
	 * @param string $name Raw name.
	 * @return string
	 */
	protected static function sanitize_sheet_name( $name ) {
		$name = preg_replace( '/[\[\]:*?\/\\\\]/', ' ', (string) $name );
		$name = trim( $name );
		if ( '' === $name ) {
			$name = 'Sheet1';
		}
		return mb_substr( $name, 0, 31 );
	}

	/**
	 * Column letter(s) from a 1-based index.
	 *
	 * @param int $index Column number.
	 * @return string
	 */
	protected static function col( $index ) {
		$name = '';
		while ( $index > 0 ) {
			$mod  = ( $index - 1 ) % 26;
			$name = chr( 65 + $mod ) . $name;
			$index = (int) floor( ( $index - $mod ) / 26 );
		}
		return $name;
	}

	/**
	 * Build sheet1.xml.
	 *
	 * First row is styled as a header.
	 *
	 * @param array $rows Rows.
	 * @return string
	 */
	protected static function sheet( $rows ) {
		$xml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
		// Persian store exports are RTL.
		$xml .= '<sheetViews><sheetView rightToLeft="1" workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
		$xml .= '<sheetFormatPr defaultRowHeight="18"/>';
		$xml .= '<sheetData>';

		foreach ( array_values( $rows ) as $r => $row ) {
			$row_num = $r + 1;
			$xml    .= '<row r="' . $row_num . '">';
			foreach ( array_values( (array) $row ) as $c => $value ) {
				$ref = self::col( $c + 1 ) . $row_num;
				$is_header = ( 0 === $r );

				if ( ! $is_header && ( is_int( $value ) || is_float( $value ) || ( is_string( $value ) && is_numeric( $value ) && preg_match( '/^-?\d+(\.\d+)?$/', $value ) ) ) ) {
					$xml .= '<c r="' . $ref . '"><v>' . ( 0 + $value ) . '</v></c>';
				} else {
					$text = null === $value ? '' : (string) $value;
					$style = $is_header ? ' s="1"' : '';
					$xml  .= '<c r="' . $ref . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">' . self::xml_escape( $text ) . '</t></is></c>';
				}
			}
			$xml .= '</row>';
		}

		$xml .= '</sheetData></worksheet>';
		return $xml;
	}

	/**
	 * [Content_Types].xml.
	 *
	 * @return string
	 */
	protected static function content_types() {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
			. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
			. '</Types>';
	}

	/**
	 * _rels/.rels.
	 *
	 * @return string
	 */
	protected static function root_rels() {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
			. '</Relationships>';
	}

	/**
	 * xl/workbook.xml.
	 *
	 * @param string $sheet_name Sheet name.
	 * @return string
	 */
	protected static function workbook( $sheet_name ) {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheets><sheet name="' . self::xml_escape( $sheet_name ) . '" sheetId="1" r:id="rId1"/></sheets>'
			. '</workbook>';
	}

	/**
	 * xl/_rels/workbook.xml.rels.
	 *
	 * @return string
	 */
	protected static function workbook_rels() {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
			. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
			. '</Relationships>';
	}

	/**
	 * xl/styles.xml: style 0 = normal, style 1 = bold header.
	 *
	 * @return string
	 */
	protected static function styles() {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
			. '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
			. '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
			. '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
			. '</styleSheet>';
	}

	/**
	 * Build a ZIP archive (stored entries, no compression) from name => contents.
	 *
	 * @param array<string,string> $files Files.
	 * @return string
	 */
	protected static function zip( $files ) {
		$data    = '';
		$central = '';
		$count   = 0;
		$now     = getdate();
		$dosTime = ( ( $now['hours'] << 11 ) | ( $now['minutes'] << 5 ) | ( (int) ( $now['seconds'] / 2 ) ) ) & 0xFFFF;
		$dosDate = ( ( ( $now['year'] - 1980 ) << 9 ) | ( $now['mon'] << 5 ) | $now['mday'] ) & 0xFFFF;

		foreach ( $files as $name => $content ) {
			$crc  = crc32( $content );
			$size = strlen( $content );
			$off  = strlen( $data );
			$name_len = strlen( $name );

			// Local file header.
			$local = "PK\x03\x04";
			$local .= pack( 'v', 20 );        // version needed.
			$local .= pack( 'v', 0x0800 );    // flags: UTF-8 names.
			$local .= pack( 'v', 0 );         // method: stored.
			$local .= pack( 'v', $dosTime );
			$local .= pack( 'v', $dosDate );
			$local .= pack( 'V', $crc );
			$local .= pack( 'V', $size );
			$local .= pack( 'V', $size );
			$local .= pack( 'v', $name_len );
			$local .= pack( 'v', 0 );
			$local .= $name;

			$data .= $local . $content;

			// Central directory record.
			$central .= "PK\x01\x02";
			$central .= pack( 'v', 20 );      // version made by.
			$central .= pack( 'v', 20 );      // version needed.
			$central .= pack( 'v', 0x0800 );
			$central .= pack( 'v', 0 );
			$central .= pack( 'v', $dosTime );
			$central .= pack( 'v', $dosDate );
			$central .= pack( 'V', $crc );
			$central .= pack( 'V', $size );
			$central .= pack( 'V', $size );
			$central .= pack( 'v', $name_len );
			$central .= pack( 'v', 0 );
			$central .= pack( 'v', 0 );
			$central .= pack( 'v', 0 );
			$central .= pack( 'v', 0 );
			$central .= pack( 'V', 0 );
			$central .= pack( 'V', $off );
			$central .= $name;
			$count++;
		}

		$cd_off = strlen( $data );
		$cd_len = strlen( $central );

		$eocd  = "PK\x05\x06";
		$eocd .= pack( 'v', 0 );
		$eocd .= pack( 'v', 0 );
		$eocd .= pack( 'v', $count );
		$eocd .= pack( 'v', $count );
		$eocd .= pack( 'V', $cd_len );
		$eocd .= pack( 'V', $cd_off );
		$eocd .= pack( 'v', 0 );

		return $data . $central . $eocd;
	}
}
