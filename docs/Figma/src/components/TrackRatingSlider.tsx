import React from 'react';
import { Slider } from './ui/slider';

interface TrackRatingSliderProps {
  rating: number;
  onRatingChange: (rating: number) => void;
  trackTitle: string;
}

export function TrackRatingSlider({ rating, onRatingChange, trackTitle }: TrackRatingSliderProps) {
  const handleValueChange = (value: number[]) => {
    onRatingChange(value[0]);
  };

  const getRatingColor = (rating: number) => {
    if (rating >= 9) return 'text-green-400';
    if (rating >= 7) return 'text-yellow-400';
    if (rating >= 5) return 'text-orange-400';
    return 'text-red-400';
  };

  const getRatingLabel = (rating: number) => {
    if (rating >= 9) return 'Шедевр';
    if (rating >= 8) return 'Отлично';
    if (rating >= 7) return 'Хорошо';
    if (rating >= 6) return 'Неплохо';
    if (rating >= 5) return 'Средне';
    if (rating >= 4) return 'Слабо';
    if (rating >= 3) return 'Плохо';
    return 'Ужас';
  };

  return (
    <div className="space-y-3">
      <div className="flex items-center justify-between">
        <span className="text-sm text-muted-foreground">Ваша оценка:</span>
        <div className="flex items-center gap-2">
          <span className={`text-2xl font-bold ${getRatingColor(rating)}`}>
            {rating}
          </span>
          <span className="text-xs text-muted-foreground">/ 10</span>
        </div>
      </div>
      
      <div className="space-y-2">
        <Slider
          value={[rating]}
          onValueChange={handleValueChange}
          max={10}
          min={1}
          step={0.1}
          className="w-full"
        />
        <div className="flex justify-between text-xs text-muted-foreground">
          <span>1</span>
          <span className={`${getRatingColor(rating)} font-medium`}>
            {getRatingLabel(rating)}
          </span>
          <span>10</span>
        </div>
      </div>
    </div>
  );
}