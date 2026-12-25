    if (!form.elements.namedItem('operational_profile')) {
      const profileField = document.createElement('input');
      profileField.type = 'hidden'; profileField.name = 'operational_profile';
      profileField.value = form.dataset.miOperationalProfile || 'AUTOMATICO';
      form.prepend(profileField);
    }

    form.querySelectorAll('.mi-custom-question').forEach((row) => {
      const type = row.querySelector('select[name="custom_question_type[]"]');
      const options = row.querySelector('[data-mi-custom-question-options]');
      const input = options?.querySelector('textarea');
      if (!type || !options || !input) return;
      const updateOptions = () => {
        const enabled = type.value === 'select';
        options.hidden = !enabled;
        input.disabled = !enabled;
        const label = row.querySelector('[name="custom_question_label[]"]');
        label.setCustomValidity(enabled && !label.value.trim() ? 'Inserisci il testo della domanda a scelta.' : '');
        const choices = new Set(input.value.split(/[\r\n|]+/).map(option => option.trim()).filter(Boolean));
        input.setCustomValidity(enabled && choices.size < 2 ? 'Inserisci almeno due opzioni diverse, una per riga.' : '');
      };
      const removed = row.querySelector('[data-mi-question-removed]');
      const retired = row.querySelector('[data-mi-question-retired-key]');
      const keyField = row.querySelector('[name="custom_question_key[]"]');
      row.querySelector('[data-mi-remove-question]')?.addEventListener('click', () => {
        row.querySelector('[name="custom_question_label[]"]').value = '';
        row.querySelector('input[type="checkbox"]').checked = false;
        input.value = '';
        type.value = 'text';
        removed.value = '1';
        updateOptions();
        row.querySelector('[name="custom_question_label[]"]').focus();
      });
      row.addEventListener('input', () => {
        if (removed && removed.value === '1' && keyField && keyField.value) {
          if (retired) retired.value = keyField.value;
          keyField.value = '';
        }
        if (removed) removed.value = '0';
        updateOptions();
      });
      type.addEventListener('change', updateOptions);
      updateOptions();
    });
    const questions = [...form.querySelectorAll('.mi-custom-question')];
    const addQuestion = form.querySelector('[data-mi-add-question]');
    if (addQuestion) {
      let visible = Math.max(1, ...questions.map((row, i) => row.querySelector('[name="custom_question_label[]"]').value.trim() ? i + 1 : 0));
      const showQuestions = () => {
        questions.forEach((row, i) => { row.hidden = i >= visible; });
        addQuestion.hidden = visible >= questions.length;
      };
      addQuestion.addEventListener('click', () => {
        visible++;
        showQuestions();
        questions[visible - 1]?.querySelector('[name="custom_question_label[]"]')?.focus();
      });
      showQuestions();
      form.addEventListener('change', () => {
        const filled = questions.findLastIndex(row => row.querySelector('[name="custom_question_label[]"]').value.trim()) + 1;
        if (filled > visible) { visible = filled; showQuestions(); }
      });
    }
