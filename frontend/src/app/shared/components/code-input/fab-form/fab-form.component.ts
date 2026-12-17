import {
  Component, computed, EventEmitter, inject, Input, OnInit, Output, Signal, signal, WritableSignal
} from '@angular/core';
import { CommonModule } from '@angular/common';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MainDataService } from '@shared/services/maindata/maindata.service';
import { CodeInputType } from '@app/app.interfaces';
import { ASSET_BASE_URL } from '@shared/asset-base-url';

@Component({
  selector: 'tc-code-keypad-form',
  imports: [CommonModule, MatIconModule, MatButtonModule],
  templateUrl: './fab-form.component.html',
  styleUrl: './fab-form.component.scss'
})
export class FabFormComponent implements OnInit {
  @Input() visualMode: CodeInputType = 'keypad-symbols-alt';
  @Input() length: number | undefined = 5;
  @Input() disabled: boolean = false;
  @Output() submitCode = new EventEmitter<string>();
  @Output() clearInput = new EventEmitter<void>();

  readonly buttonIcons: { [key: number]: string } = {
    1: 'star',
    2: 'favorite',
    3: 'crop_square',
    4: 'bedtime',
    5: 'sentiment_satisfied',
    6: 'cloud',
    7: 'filter_vintage',
    8: 'wb_sunny',
    9: 'change_history'
  };

  private readonly altIconsUrl = `${inject(ASSET_BASE_URL)}assets/icons/code_input_alt`;

  readonly altButtonIcons: { [key: number]: string } = {
    1: `${this.altIconsUrl}/apple.png`,
    2: `${this.altIconsUrl}/house.png`,
    3: `${this.altIconsUrl}/cup.png`,
    4: `${this.altIconsUrl}/sun.png`,
    5: `${this.altIconsUrl}/book.png`,
    6: `${this.altIconsUrl}/eye.png`
  };

  activeIconSet: { [key: number]: string } = this.buttonIcons;

  selectedValues: WritableSignal<(number | null)[]> = signal<(number | null)[]>([]);
  activeValueIndex: Signal<number> = computed(() => this.selectedValues().indexOf(null));

  constructor(private mds: MainDataService) {}

  ngOnInit(): void {
    this.activeIconSet = this.visualMode === 'keypad-symbols-alt' ? this.altButtonIcons : this.buttonIcons;
    this.selectedValues = signal<(number | null)[]>(Array(this.length).fill(null));
  }

  onSelect(selectedValue: string): void {
    if (this.selectedValues().every(val => val === null)) {
      this.clearInput.emit();
    }
    this.selectedValues.update(selectedValues => {
      const copy = [...selectedValues];
      copy[this.activeValueIndex()] = parseInt(selectedValue, 10);
      return copy;
    });
    // Auto-submit when all values are selected
    if (this.selectedValues().every(icon => icon !== null)) {
      this.submitCode.emit(this.selectedValues().join(''));
    }
  }

  removeLastInput(): void {
    this.selectedValues.update(selectedValues => {
      const copy = [...selectedValues];
      const lastIndex = copy.indexOf(null);
      if (lastIndex === -1) {
        copy[copy.length - 1] = null;
      } else if (lastIndex > 0) {
        copy[lastIndex - 1] = null;
      }
      return copy;
    });
  }

  clear(): void {
    this.selectedValues.set(Array(this.length).fill(null));
  }
}
