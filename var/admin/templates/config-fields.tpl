{% for field in settings_rows %}
<div class="setting-field {{ field.wide }}">
    {% if field.is_choices %}<fieldset class="setting-choices" aria-describedby="{{ field.id }}-choices-help">
        <legend>{{ field.label }}</legend>
        <input type="hidden" name="{{ field.name }}[]" value="" />
        {% for option in field.options %}<label class="setting-choice"><input type="checkbox" name="{{ field.name }}[]" value="{{ option.value }}" {{ option.checked }} /> {{ option.label }}</label>
        {% endfor %}
        <small id="{{ field.id }}-choices-help">{{ field.help }}</small>
        {% if field.has_error %}<small class="field-error" role="alert">{{ field.error }}</small>{% endif %}
    </fieldset>{% else %}
    <label>
        <span>{{ field.label }}</span>
        {% if field.is_textarea %}<textarea name="{{ field.name }}"{% if field.maxlength %} maxlength="{{ field.maxlength }}"{% endif %} rows="{{ field.text_rows }}" aria-describedby="{{ field.id }}-help">{{ field.value }}</textarea>{% endif %}
        {% if field.is_select %}<select name="{{ field.name }}" aria-describedby="{{ field.id }}-help">
        {% for option in field.options %}
            <option value="{{ option.value }}" {% if option.selected %}selected="selected"{% endif %}>{{ option.label }}</option>
        {% endfor %}
        </select>{% endif %}
        {% if field.is_toggle %}<input type="hidden" name="{{ field.name }}" value="0" /><input type="checkbox" name="{{ field.name }}" value="1" {% if field.checked %}checked="checked"{% endif %} aria-describedby="{{ field.id }}-help" />{% endif %}
        {% if field.is_input %}<input type="{{ field.input_type }}" name="{{ field.name }}" {{ field.picker }} value="{{ field.value }}"{% if field.maxlength %} maxlength="{{ field.maxlength }}"{% endif %}{% if field.placeholder %} placeholder="{{ field.placeholder }}"{% endif %}{% if field.required %} required{% endif %}{% if field.is_image %} data-p3-image-field{% endif %} aria-describedby="{{ field.id }}-help" />{% endif %}
        {% if field.pending %}<small class="pending-field">{{ field.pending_label }}</small>{% endif %}
        <small id="{{ field.id }}-help">{{ field.help }}</small>
        {% if field.has_error %}<small class="field-error" role="alert">{{ field.error }}</small>{% endif %}
    </label>{% endif %}
    {% if field.has_teaching %}<details class="setting-teaching">
        <summary>{{ setting_more }}</summary>
        {% for paragraph in field.paragraphs %}<p>{{ paragraph.text }}</p>{% endfor %}
    </details>{% endif %}
</div>
{% endfor %}
