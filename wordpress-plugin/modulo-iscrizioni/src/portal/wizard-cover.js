	const backUrl = form.dataset.miBackUrl || '';
	const coverImage = form.querySelector('[name="cover_image"][data-mi-max-bytes]');
	const coverImageStatus = form.querySelector('[data-mi-image-status]');
	let coverImagePreparing = false;
	const validateCoverImage = () => {
	  if (!coverImage) return true;
	  const file = coverImage.files?.[0];
	  const maximum = Number.parseInt(coverImage.dataset.miMaxBytes || '0', 10);
	  coverImage.setCustomValidity(coverImagePreparing ? 'Attendi il completamento della preparazione dell’immagine.' : (file && maximum && file.size > maximum ? 'L’immagine in evidenza non può superare 2 MB.' : ''));
	  return coverImage.reportValidity();
	};
	const resizeCoverImage = async () => {
	  const file = coverImage?.files?.[0];
	  if (!file || !file.type.startsWith('image/')) return validateCoverImage();
	  const maximum = Number.parseInt(coverImage.dataset.miMaxBytes || '0', 10);
	  coverImagePreparing = true;
	  if (coverImageStatus) coverImageStatus.textContent = 'Preparazione dell’immagine…';
	  try {
		const bitmap = await createImageBitmap(file);
		if (file.size <= maximum && bitmap.width <= 2400 && bitmap.height <= 2400) {
		  bitmap.close();
		  if (coverImageStatus) coverImageStatus.textContent = 'Immagine pronta.';
		  return true;
		}
		const scale = Math.min(1, 2400 / bitmap.width, 2400 / bitmap.height);
		const canvas = document.createElement('canvas');
		canvas.width = Math.max(1, Math.round(bitmap.width * scale));
		canvas.height = Math.max(1, Math.round(bitmap.height * scale));
		canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
		bitmap.close();
		const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', .84));
		if (!blob) throw new Error('conversione-non-riuscita');
		const files = new DataTransfer();
		files.items.add(new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() }));
		coverImage.files = files.files;
		if (coverImageStatus) coverImageStatus.textContent = 'Immagine ottimizzata e pronta.';
		return true;
	  } catch (error) {
		coverImage.setCustomValidity('Non è stato possibile preparare l’immagine. Scegline una più piccola.');
		if (coverImageStatus) coverImageStatus.textContent = 'Non è stato possibile preparare l’immagine.';
		return false;
	  } finally {
		coverImagePreparing = false;
	  }
	};
	coverImage?.addEventListener('change', resizeCoverImage);
