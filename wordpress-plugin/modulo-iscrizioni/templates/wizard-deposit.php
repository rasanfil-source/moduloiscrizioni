<?php
defined( 'ABSPATH' ) || exit;
$wizard_fixed_deposit = 'PERCENTAGE' !== $deposit_mode_selected;
?>
<div data-mi-deposit>
	<label><span>Come calcolare la caparra</span>
		<select name="deposit_mode" data-mi-deposit-mode>
			<option value="PERCENTAGE" <?php selected( ! $wizard_fixed_deposit, true ); ?>>Percentuale (%)</option>
			<option value="FIXED" <?php selected( $wizard_fixed_deposit, true ); ?>>Importo fisso (€)</option>
		</select>
	</label>
	<label data-mi-deposit-percentage <?php echo $wizard_fixed_deposit ? 'hidden' : ''; ?>>Percentuale caparra (%)
		<input type="number" name="deposit_percentage" min="1" max="99" value="<?php echo esc_attr( min( 99, max( 1, absint( $value( '_mi_deposit_percentage', 30 ) ) ) ) ); ?>">
	</label>
	<label data-mi-deposit-fixed <?php echo $wizard_fixed_deposit ? '' : 'hidden'; ?>><span>Importo fisso della caparra (€)</span>
		<input name="deposit_fixed" inputmode="decimal" placeholder="Es. 150,00" value="<?php echo esc_attr( number_format( absint( $value( '_mi_deposit_fixed_cents', 0 ) ) / 100, 2, ',', '' ) ); ?>">
	</label>
</div>
