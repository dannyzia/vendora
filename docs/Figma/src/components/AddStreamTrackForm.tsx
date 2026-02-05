import React from 'react';
import { Button } from './ui/button';
import { Input } from './ui/input';
import { Label } from './ui/label';
import { Card, CardContent, CardHeader, CardTitle } from './ui/card';
import { Plus, Music2, User, Globe, Tag, Clock } from 'lucide-react';
import { motion } from 'motion/react';

interface AddStreamTrackFormProps {
  onAddTrack: (track: {
    title: string;
    artist: string;
    url?: string;
    genre?: string;
    duration?: string;
  }) => void;
}

export function AddStreamTrackForm({ onAddTrack }: AddStreamTrackFormProps) {
  const [title, setTitle] = React.useState('');
  const [artist, setArtist] = React.useState('');
  const [url, setUrl] = React.useState('');
  const [genre, setGenre] = React.useState('');
  const [duration, setDuration] = React.useState('');

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (title.trim() && artist.trim()) {
      onAddTrack({
        title: title.trim(),
        artist: artist.trim(),
        url: url.trim() || undefined,
        genre: genre.trim() || undefined,
        duration: duration.trim() || undefined,
      });
      setTitle('');
      setArtist('');
      setUrl('');
      setGenre('');
      setDuration('');
    }
  };

  return (
    <motion.div
      initial={{ opacity: 0, y: 20, scale: 0.95 }}
      animate={{ opacity: 1, y: 0, scale: 1 }}
      exit={{ opacity: 0, y: -20, scale: 0.95 }}
      transition={{ duration: 0.3 }}
    >
      <Card className="border-border/30 bg-card/60 backdrop-blur-sm shadow-xl shadow-purple-500/10">
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <motion.div
              whileHover={{ rotate: 180 }}
              transition={{ duration: 0.3 }}
              className="w-8 h-8 bg-gradient-to-br from-purple-500 to-pink-500 rounded-lg flex items-center justify-center shadow-lg"
            >
              <Plus className="w-4 h-4 text-white" />
            </motion.div>
            <span className="bg-gradient-to-r from-purple-400 to-pink-400 bg-clip-text text-transparent">
              Добавить новый трек
            </span>
          </CardTitle>
        </CardHeader>
        <CardContent>
          <form onSubmit={handleSubmit} className="space-y-6">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <motion.div
                initial={{ opacity: 0, x: -20 }}
                animate={{ opacity: 1, x: 0 }}
                transition={{ duration: 0.4, delay: 0.1 }}
                className="space-y-2"
              >
                <Label htmlFor="title" className="flex items-center gap-2">
                  <Music2 className="w-4 h-4 text-purple-400" />
                  Название трека *
                </Label>
                <Input
                  id="title"
                  type="text"
                  value={title}
                  onChange={(e) => setTitle(e.target.value)}
                  placeholder="Введите название трека"
                  required
                  className="bg-input-background/50 border-border/50 focus:border-purple-500 transition-all duration-200"
                />
              </motion.div>
              
              <motion.div
                initial={{ opacity: 0, x: 20 }}
                animate={{ opacity: 1, x: 0 }}
                transition={{ duration: 0.4, delay: 0.2 }}
                className="space-y-2"
              >
                <Label htmlFor="artist" className="flex items-center gap-2">
                  <User className="w-4 h-4 text-purple-400" />
                  Исполнитель *
                </Label>
                <Input
                  id="artist"
                  type="text"
                  value={artist}
                  onChange={(e) => setArtist(e.target.value)}
                  placeholder="Введите имя исполнителя"
                  required
                  className="bg-input-background/50 border-border/50 focus:border-purple-500 transition-all duration-200"
                />
              </motion.div>
              
              <motion.div
                initial={{ opacity: 0, x: -20 }}
                animate={{ opacity: 1, x: 0 }}
                transition={{ duration: 0.4, delay: 0.3 }}
                className="space-y-2"
              >
                <Label htmlFor="genre" className="flex items-center gap-2">
                  <Tag className="w-4 h-4 text-purple-400" />
                  Жанр
                  <span className="text-xs text-muted-foreground">(необязательно)</span>
                </Label>
                <Input
                  id="genre"
                  type="text"
                  value={genre}
                  onChange={(e) => setGenre(e.target.value)}
                  placeholder="Введите жанр"
                  className="bg-input-background/50 border-border/50 focus:border-purple-500 transition-all duration-200"
                />
              </motion.div>
              
              <motion.div
                initial={{ opacity: 0, x: 20 }}
                animate={{ opacity: 1, x: 0 }}
                transition={{ duration: 0.4, delay: 0.4 }}
                className="space-y-2"
              >
                <Label htmlFor="duration" className="flex items-center gap-2">
                  <Clock className="w-4 h-4 text-purple-400" />
                  Длительность
                  <span className="text-xs text-muted-foreground">(необязательно)</span>
                </Label>
                <Input
                  id="duration"
                  type="text"
                  value={duration}
                  onChange={(e) => setDuration(e.target.value)}
                  placeholder="3:45"
                  className="bg-input-background/50 border-border/50 focus:border-purple-500 transition-all duration-200"
                />
              </motion.div>
              
              <motion.div
                initial={{ opacity: 0, y: 20 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.4, delay: 0.5 }}
                className="space-y-2 md:col-span-2"
              >
                <Label htmlFor="url" className="flex items-center gap-2">
                  <Globe className="w-4 h-4 text-purple-400" />
                  Ссылка на трек
                  <span className="text-xs text-muted-foreground">(необязательно)</span>
                </Label>
                <Input
                  id="url"
                  type="url"
                  value={url}
                  onChange={(e) => setUrl(e.target.value)}
                  placeholder="https://youtube.com/watch?v=..."
                  className="bg-input-background/50 border-border/50 focus:border-purple-500 transition-all duration-200"
                />
              </motion.div>
            </div>
            
            <motion.div
              initial={{ opacity: 0, y: 20 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ duration: 0.4, delay: 0.6 }}
            >
              <Button 
                type="submit" 
                className="w-full bg-gradient-to-r from-purple-500 to-pink-500 hover:from-purple-600 hover:to-pink-600 text-white border-0 shadow-lg hover:shadow-xl transition-all duration-200"
              >
                <Plus className="w-4 h-4 mr-2" />
                Добавить трек
              </Button>
            </motion.div>
          </form>
        </CardContent>
      </Card>
    </motion.div>
  );
}