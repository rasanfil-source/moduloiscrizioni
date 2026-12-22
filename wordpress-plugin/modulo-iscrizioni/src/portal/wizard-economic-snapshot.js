	const economicSteps = [...form.querySelectorAll('[data-mi-step=quotes], [data-mi-step=transport], [data-mi-step=payments]')];
	const economicChangeConfirmed = form.elements.namedItem('economic_change_confirmed');
	const economicSnapshot = () => JSON.stringify([...economicSteps.flatMap(step => [...step.querySelectorAll('input,select,textarea')])].map((field) => ({
		name: field.name,
		type: field.type,
		value: field.value,
		checked: field.type === 'checkbox' || field.type === 'radio' ? field.checked : null,
		selected: field.tagName === 'SELECT' && field.multiple ? [...field.selectedOptions].map((option) => option.value) : null,
	})));
	let initialEconomicSnapshot = null;
	// Lo snapshot si acquisisce dopo aver renderizzato i campi dinamici e prima del ripristino.
	const resetEconomicConfirmation = () => {

		if (economicChangeConfirmed) economicChangeConfirmed.value = '0';
	};
	['input', 'change'].forEach((eventName) => economicSteps.forEach(step => step.addEventListener(eventName, resetEconomicConfirmation)));
	let validateWizardRelations = () => {};
    if (save) next.parentElement.append(save);
