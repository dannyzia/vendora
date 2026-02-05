import React from 'react';
import { Card, CardContent, CardHeader, CardTitle } from './ui/card';
import { Button } from './ui/button';
import { Slider } from './ui/slider';
import { Badge } from './ui/badge';
import { ArrowLeft, Music, Headphones, Mic, Settings, Star, Crown, Trophy } from 'lucide-react';
import { motion } from 'motion/react';

export interface DetailedRating {
  vibe: number;
  lyrics: number;
  mixing: number;
}

export interface StreamTrack {
  id: string;
  title: string;
  artist: string;
  url?: string;
  genre?: string;
  rating: number;
  detailedRating?: DetailedRating;
  addedAt: Date;
  duration?: string;
}

interface TrackRatingPageProps {
  track: StreamTrack;
  onRateTrack: (trackId: string, detailedRating: DetailedRating) => void;
  onBack: () => void;
}

export function TrackRatingPage({ track, onRateTrack, onBack }: TrackRatingPageProps) {
  const [vibe, setVibe] = React.useState(track.detailedRating?.vibe || 5);
  const [lyrics, setLyrics] = React.useState(track.detailedRating?.lyrics || 5);
  const [mixing, setMixing] = React.useState(track.detailedRating?.mixing || 5);

  const averageRating = (vibe + lyrics + mixing) / 3;

  const getRatingTitle = (category: string, rating: number) => {
    if (rating >= 9.5) {
      switch (category) {
        case 'vibe': return 'Гений атмосферы';
        case 'lyrics': return 'Мастер слова';
        case 'mixing': return 'Гений сведения';
      }
    } else if (rating >= 9) {
      switch (category) {
        case 'vibe': return 'Божественный вайб';
        case 'lyrics': return 'Поэтический талант';
        case 'mixing': return 'Инженер-виртуоз';
      }
    } else if (rating >= 8) {
      switch (category) {
        case 'vibe': return 'Отличная атмосфера';
        case 'lyrics': return 'Крутой текст';
        case 'mixing': return 'Качественное сведение';
      }
    } else if (rating >= 7) {
      return 'Хорошо';
    } else if (rating >= 5) {
      return 'Средне';
    } else {
      return 'Слабо';
    }
  };

  const getRatingColor = (rating: number) => {
    if (rating >= 9) return 'from-yellow-400 to-amber-500';
    if (rating >= 8) return 'from-green-400 to-emerald-500';
    if (rating >= 7) return 'from-blue-400 to-cyan-500';
    if (rating >= 5) return 'from-orange-400 to-red-500';
    return 'from-red-500 to-pink-600';
  };

  const getAverageColor = (avg: number) => {
    if (avg >= 9) return 'text-yellow-400';
    if (avg >= 7) return 'text-green-400';
    if (avg >= 5) return 'text-blue-400';
    return 'text-red-400';
  };

  const handleSave = () => {
    onRateTrack(track.id, { vibe, lyrics, mixing });
    onBack();
  };

  const RatingSlider = ({ 
    title, 
    value, 
    onChange, 
    icon: Icon, 
    category 
  }: {
    title: string;
    value: number;
    onChange: (value: number) => void;
    icon: any;
    category: string;
  }) => (
    <motion.div
      initial={{ opacity: 0, y: 20 }}
      animate={{ opacity: 1, y: 0 }}
      transition={{ duration: 0.4 }}
      className="space-y-4"
    >
      <Card className="border-border/30 bg-card/60 backdrop-blur-sm hover:shadow-lg transition-all duration-300">
        <CardHeader className="pb-3">
          <CardTitle className="flex items-center gap-3">
            <div className={`w-10 h-10 bg-gradient-to-br ${getRatingColor(value)} rounded-lg flex items-center justify-center shadow-lg`}>
              <Icon className="w-5 h-5 text-white" />
            </div>
            <div className="flex-1">
              <div className="flex items-center justify-between">
                <span>{title}</span>
                <div className="flex items-center gap-2">
                  <span className={`text-2xl font-bold ${getAverageColor(value)}`}>
                    {value.toFixed(1)}
                  </span>
                  <span className="text-xs text-muted-foreground">/ 10</span>
                </div>
              </div>
              <div className="flex items-center gap-2 mt-1">
                <Badge 
                  variant="secondary" 
                  className={`text-xs bg-gradient-to-r ${getRatingColor(value)} text-white border-0`}
                >
                  {getRatingTitle(category, value)}
                </Badge>
                {value >= 9.5 && <Crown className="w-4 h-4 text-yellow-400" />}
                {value >= 9 && value < 9.5 && <Trophy className="w-4 h-4 text-amber-400" />}
                {value >= 8 && value < 9 && <Star className="w-4 h-4 text-green-400" />}
              </div>
            </div>
          </CardTitle>
        </CardHeader>
        <CardContent className="pt-0">
          <div className="space-y-3">
            <Slider
              value={[value]}
              onValueChange={(values) => onChange(values[0])}
              max={10}
              min={1}
              step={0.1}
              className="w-full"
            />
            <div className="flex justify-between text-xs text-muted-foreground">
              <span>1</span>
              <span className={`${getAverageColor(value)} font-medium`}>
                {getRatingTitle(category, value)}
              </span>
              <span>10</span>
            </div>
          </div>
        </CardContent>
      </Card>
    </motion.div>
  );

  return (
    <motion.div
      initial={{ opacity: 0, scale: 0.95 }}
      animate={{ opacity: 1, scale: 1 }}
      exit={{ opacity: 0, scale: 0.95 }}
      transition={{ duration: 0.3 }}
      className="min-h-screen bg-gradient-to-br from-slate-900 via-purple-900/20 to-slate-900 p-4"
    >
      {/* Background */}
      <div className="fixed inset-0 opacity-40">
        <div className="absolute inset-0 bg-gradient-to-br from-purple-500/5 to-pink-500/5"></div>
        <div className="absolute inset-0 bg-[radial-gradient(circle_at_50%_50%,rgba(168,85,247,0.1),transparent_70%)]"></div>
      </div>

      <div className="relative max-w-4xl mx-auto space-y-6">
        {/* Header */}
        <motion.div
          initial={{ opacity: 0, y: -20 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.4 }}
          className="flex items-center gap-4"
        >
          <Button
            variant="outline"
            size="sm"
            onClick={onBack}
            className="border-border/50 bg-card/50 backdrop-blur-sm hover:bg-accent/50"
          >
            <ArrowLeft className="w-4 h-4 mr-2" />
            Назад
          </Button>
          <div className="flex-1">
            <h1 className="bg-gradient-to-r from-purple-400 to-pink-400 bg-clip-text text-transparent">
              Оценка трека
            </h1>
            <p className="text-muted-foreground text-sm">
              Оцените каждый аспект от 1 до 10
            </p>
          </div>
        </motion.div>

        {/* Track Info */}
        <motion.div
          initial={{ opacity: 0, y: 20 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.4, delay: 0.1 }}
        >
          <Card className="border-border/30 bg-card/60 backdrop-blur-sm">
            <CardContent className="p-6">
              <div className="flex items-center gap-4">
                <div className={`w-16 h-16 bg-gradient-to-br ${getRatingColor(averageRating)} rounded-xl flex items-center justify-center shadow-lg`}>
                  <Music className="w-8 h-8 text-white" />
                </div>
                <div className="flex-1">
                  <h2 className="text-foreground">{track.title}</h2>
                  <p className="text-muted-foreground">{track.artist}</p>
                  {track.genre && (
                    <Badge variant="secondary" className="mt-2 text-xs">
                      {track.genre}
                    </Badge>
                  )}
                </div>
                <div className="text-right">
                  <div className="flex items-center gap-2">
                    <span className="text-sm text-muted-foreground">Средний балл:</span>
                    <span className={`text-3xl font-bold ${getAverageColor(averageRating)}`}>
                      {averageRating.toFixed(1)}
                    </span>
                  </div>
                  <p className="text-xs text-muted-foreground mt-1">
                    {averageRating >= 9 ? '🔥 Шедевр' : 
                     averageRating >= 7 ? '✨ Отлично' : 
                     averageRating >= 5 ? '👌 Хорошо' : '🤔 Так себе'}
                  </p>
                </div>
              </div>
            </CardContent>
          </Card>
        </motion.div>

        {/* Rating Categories */}
        <div className="grid grid-cols-1 md:grid-cols-1 gap-6">
          <RatingSlider
            title="Вайб / Атмосфера"
            value={vibe}
            onChange={setVibe}
            icon={Headphones}
            category="vibe"
          />
          
          <RatingSlider
            title="Текст / Лирика"
            value={lyrics}
            onChange={setLyrics}
            icon={Mic}
            category="lyrics"
          />
          
          <RatingSlider
            title="Сведение / Звук"
            value={mixing}
            onChange={setMixing}
            icon={Settings}
            category="mixing"
          />
        </div>

        {/* Save Button */}
        <motion.div
          initial={{ opacity: 0, y: 20 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.4, delay: 0.5 }}
          className="flex justify-center pt-4"
        >
          <Button
            onClick={handleSave}
            className="bg-gradient-to-r from-purple-500 to-pink-500 hover:from-purple-600 hover:to-pink-600 text-white border-0 shadow-lg px-8 py-3"
          >
            Сохранить оценку
          </Button>
        </motion.div>
      </div>
    </motion.div>
  );
}