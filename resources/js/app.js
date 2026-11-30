import './bootstrap';
import DateUtils from './dateUtils';

window.DateUtils = DateUtils;
window.formatDate = DateUtils.formatDate;
window.formatDateTime = DateUtils.formatDateTime;
window.parseDate = DateUtils.parseDate;
window.parseDateTime = DateUtils.parseDateTime;
