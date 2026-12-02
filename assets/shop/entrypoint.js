import { Application } from '@hotwired/stimulus';

import AutocompleteController from './controllers/autocomplete_controller';
import './styles/autocomplete.css';

// A dedicated Stimulus application: it only knows this plugin's controller, so it never
// conflicts with the controllers registered by the shop (they ignore this identifier).
const application = Application.start();
application.register('akawaka-search-autocomplete', AutocompleteController);
